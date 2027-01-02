import { useState, useEffect, useRef } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { messageRefus, paiementCarteApi, sejourApi } from '../../services/api'
import { PaiementCarte } from '../common/PaiementCarte'
import { SelectionPhotos } from '../common/SelectionPhotos'
import { usePhotosEnAttente } from '../../hooks/usePhotosEnAttente'
import { formatEuros } from '../../utils/calcul'
import { lireMontant } from '../../utils/saisie'
import type { Facture, ModePaiement } from '../../types'
import type { GardienStep } from '../../pages/GardienPage'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'

interface EncaissementProps {
  onNavigate: (step: GardienStep) => void
  sejourId?: string
  onReglee?: (facture: Facture) => void
}

/** G5 — Encaissement du paiement */
export function Encaissement({ onNavigate, sejourId, onReglee }: EncaissementProps) {
  const { sejour } = useSejourByIdOrCurrent(sejourId)
  const [solde, setSolde] = useState<number | null>(null)
  const [loading, setLoading] = useState(true)
  const [mode, setMode] = useState<ModePaiement>('CHEQUE')
  const [numeroCheque, setNumeroCheque] = useState('')
  const selection = usePhotosEnAttente()
  const [carte, setCarte] = useState(false)
  // Vide : tout le solde.
  const [montant, setMontant] = useState('')
  const [refusMontant, setRefusMontant] = useState('')
  const [message, setMessage] = useState('')
  const annonce = useRef<HTMLOutputElement>(null)
  const [saving, setSaving] = useState(false)
  const [chargementKo, setChargementKo] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)

  useEffect(() => {
    if (!sejour) return
    sejourApi.getFacture(sejour.id)
      .then((facture) => {
        if (!facture.correctionOuverte && facture.solde > 0.005) setSolde(facture.solde)
      })
      .catch((err) => {
        console.error('Erreur chargement facture:', err)
        setChargementKo(true)
      })
      .finally(() => setLoading(false))
    paiementCarteApi.etat(sejour.id)
      .then((etat) => setCarte(etat.disponible))
      .catch(() => setCarte(false))
  }, [sejour])

  const paiementCarteRecu = async () => {
    if (!sejour) return
    const facture = await sejourApi.getFacture(sejour.id).catch(() => null)
    if (!facture) {
      setSaveError('Impossible de relire la facture. Vérifiez la connexion avant tout nouvel encaissement.')
      return
    }
    if (facture.solde > 0.005) {
      setSolde(facture.solde)
      return
    }
    onReglee?.(facture)
    onNavigate('succes')
  }

  const photoManquante = mode === 'CHEQUE' && selection.photos.length === 0

  const handleConfirmer = async () => {
    if (!sejour) return
    const saisi = montant.trim() === '' ? solde! : lireMontant(montant)
    if (saisi === null || saisi <= 0 || saisi > solde! + 0.005) {
      setRefusMontant(`Indiquez un montant entre 0 et ${formatEuros(solde!)}.`)
      return
    }
    const partiel = solde! - saisi > 0.005
    const confirme = window.confirm(partiel
      ? `Confirmer la réception de ${formatEuros(saisi)} ?\n\nIl restera ${formatEuros(solde! - saisi)} à encaisser.`
      : 'Confirmer le règlement ?\n\nLa facture sera marquée payée : seul le trésorier pourra la corriger.')
    if (!confirme) return
    setSaving(true)
    setSaveError(null)
    try {
      const facture = await sejourApi.reglerFacture(sejour.id, {
        mode,
        montant: partiel ? saisi : undefined,
        reference: mode === 'CHEQUE' ? numeroCheque : undefined,
        photos: mode === 'CHEQUE' ? selection.images : undefined,
      })
      if (partiel) {
        // Calculé ici : un rechargement en échec ferait saisir le paiement deux fois.
        setSolde(Math.round((solde! - saisi) * 100) / 100)
        setMontant('')
        setNumeroCheque('')
        selection.vider()
        setMessage(`${formatEuros(saisi)} encaissés.`)
        annonce.current?.focus()
        return
      }
      onReglee?.(facture)
      onNavigate('succes')
    } catch (err) {
      console.error('Erreur encaissement:', err)
      setSaveError(messageRefus(err, [400, 403, 409]) ?? 'Une erreur est survenue. Vérifiez le montant restant avant de réessayer.')
      // La réponse a pu se perdre après l'enregistrement.
      sejourApi.getFacture(sejour.id).then((f) => setSolde(f.solde)).catch(() => {})
    } finally {
      setSaving(false)
    }
  }

  if (loading) return <LoadingSpinner message="Chargement de la facture..." />
  if (chargementKo) return <ErrorBanner message="Impossible de charger la facture. Vérifiez la connexion, puis revenez sur cet écran." />
  if (solde === null) return <ErrorBanner message="Aucune facture à encaisser pour ce séjour." />

  return (
    <>
      <div className={styles.scrollArea}>
        {saveError && <ErrorBanner message={saveError} onDismiss={() => setSaveError(null)} />}

        {/* Montant total */}
        <div className={styles.totalMontant}>
          <div className={styles.totalMontantValue}>
            {formatEuros(solde)}
          </div>
          <div className={styles.totalMontantLabel}>Montant à encaisser</div>
        </div>

        <output ref={annonce} tabIndex={-1}>{message}</output>

        {/* Mode de paiement */}
        <fieldset className={styles.payMode}>
          <legend><h2 className={styles.cardTitle}>Mode de paiement</h2></legend>
          <label className={`${styles.payChip} ${mode === 'CHEQUE' ? styles.payChipSelected : ''}`}>
            <input type="radio" className="sr-only" name="mode-paiement" checked={mode === 'CHEQUE'} onChange={() => setMode('CHEQUE')} />
            <span className={styles.payIcon} aria-hidden="true">📝</span>
            <span className={styles.payLabel}>Chèque</span>
          </label>
          <label className={`${styles.payChip} ${mode === 'ESPECES' ? styles.payChipSelected : ''}`}>
            <input type="radio" className="sr-only" name="mode-paiement" checked={mode === 'ESPECES'} onChange={() => setMode('ESPECES')} />
            <span className={styles.payIcon} aria-hidden="true">💶</span>
            <span className={styles.payLabel}>Espèces</span>
          </label>
          {carte ? (
            <label className={`${styles.payChip} ${mode === 'CB' ? styles.payChipSelected : ''}`} style={{ gridColumn: '1 / -1' }}>
              <input type="radio" className="sr-only" name="mode-paiement" checked={mode === 'CB'} onChange={() => setMode('CB')} />
              <span className={styles.payIcon} aria-hidden="true">💳</span>
              <span className={styles.payLabel}>Carte</span>
            </label>
          ) : (
            <button type="button" className={`${styles.payChip} ${styles.payChipDisabled}`} disabled>
              <span className={styles.payIcon} aria-hidden="true">💳</span>
              <span className={styles.payLabel}>Carte — indisponible</span>
            </button>
          )}
        </fieldset>

        {mode !== 'CB' && (
          <div className={styles.formGroup}>
            <label className={styles.formLabel} htmlFor="montant-recu">Montant reçu (€), vide si tout est réglé</label>
            <ChampNombre format="montant" id="montant-recu" className={styles.formInput} value={montant} erreur={refusMontant}
              onChange={(v) => { setMontant(v); setRefusMontant(''); setMessage('') }} />
          </div>
        )}

        {/* Détails chèque */}
        {mode === 'CHEQUE' && (
          <div className={styles.card} style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            <h2 className={styles.cardTitle}>Photo du chèque (obligatoire)</h2>
            <SelectionPhotos selection={selection} desactive={saving} />
            <div className={styles.formGroup}>
              <label className={styles.formLabel} htmlFor="numero-cheque">
                N° du chèque
              </label>
              <ChampNombre format="entier"
                id="numero-cheque"
                className={styles.formInput}
                value={numeroCheque}
                onChange={setNumeroCheque}
                placeholder="Ex: 7654321"
              />
            </div>
          </div>
        )}

        {mode === 'CB' && sejour && (
          <div className={styles.card}>
            <PaiementCarte sejourId={sejour.id} objet="SOLDE" peutProposer onPaiement={paiementCarteRecu} />
          </div>
        )}

        <div className={styles.infoBox}>
          <span aria-hidden="true">🏦</span>
          <span>Paiement par virement : rien à saisir ici, le trésorier confirmera la réception.</span>
        </div>
      </div>

      {/* Par carte, seul HelloAsso confirme : rien à valider ici. */}
      {mode !== 'CB' && <div className={styles.bottomBar}>
        <button
          className="btn-primary"
          onClick={handleConfirmer}
          disabled={saving || selection.preparation || photoManquante}
        >
          {saving ? 'Confirmation...' : photoManquante ? 'Ajoutez la photo du chèque' : <>Confirmer l'encaissement <span aria-hidden="true">✓</span></>}
        </button>
      </div>}
    </>
  )
}
