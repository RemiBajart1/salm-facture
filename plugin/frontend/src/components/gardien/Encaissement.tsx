import { useState, useEffect, useRef } from 'react'
import { ChampNombre } from '../common/ChampNombre'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { messageRefus, sejourApi } from '../../services/api'
import { FormatPhotoError, reduirePhoto } from '../../utils/photo'
import { formatEuros } from '../../utils/calcul'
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
  const [photoFiles, setPhotoFiles] = useState<File[]>([])
  const fileInputRef = useRef<HTMLInputElement>(null)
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
  }, [sejour])

  const photoManquante = mode === 'CHEQUE' && photoFiles.length === 0

  const handleConfirmer = async () => {
    if (!sejour) return
    const confirme = window.confirm(
      'Confirmer le règlement ?\n\nLa facture sera marquée payée : seul le trésorier pourra la corriger.',
    )
    if (!confirme) return
    setSaving(true)
    setSaveError(null)
    try {
      const facture = await sejourApi.reglerFacture(sejour.id, {
        mode,
        reference: mode === 'CHEQUE' ? numeroCheque : undefined,
        photos: mode === 'CHEQUE' ? await Promise.all(photoFiles.map(reduirePhoto)) : undefined,
      })
      onReglee?.(facture)
      onNavigate('succes')
    } catch (err) {
      console.error('Erreur encaissement:', err)
      setSaveError(err instanceof FormatPhotoError ? err.message : messageRefus(err, [400, 403, 409]) ?? 'Une erreur est survenue. Veuillez réessayer.')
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
          <button type="button" className={`${styles.payChip} ${styles.payChipDisabled}`} disabled>
            <span className={styles.payIcon} aria-hidden="true">💳</span>
            <span className={styles.payLabel}>Carte — bientôt</span>
          </button>
        </fieldset>

        {/* Détails chèque */}
        {mode === 'CHEQUE' && (
          <div className={styles.card} style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
            <h2 className={styles.cardTitle}>Photo du chèque (obligatoire)</h2>
            <input
              ref={fileInputRef}
              type="file"
              required
              accept="image/*"
              style={{ display: 'none' }}
              multiple
            onChange={(e) => {
                setPhotoFiles(Array.from(e.target.files ?? []))
              }}
            />
            <button
              type="button"
              className={`${styles.photoArea} ${photoFiles.length > 0 ? styles.photoAreaDone : ''}`}
              onClick={() => fileInputRef.current?.click()}
            >
              {photoFiles.length > 0 ? (
                <>
                  <div style={{ fontSize: 32 }} aria-hidden="true">✅</div>
                  <span className="sr-only">Photos sélectionnées, appuyer pour changer :</span>
                  {photoFiles.map((f) => (
                    <div key={f.name} style={{ fontSize: 13, color: 'var(--forest)' }}>{f.name}</div>
                  ))}
                </>
              ) : (
                <>
                  <div style={{ fontSize: 32 }} aria-hidden="true">📷</div>
                  <div style={{ fontSize: 13, color: 'var(--text-muted)' }}>
                    Appuyer pour prendre une ou plusieurs photos du chèque
                  </div>
                </>
              )}
            </button>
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

        <div className={styles.infoBox}>
          <span aria-hidden="true">🏦</span>
          <span>Paiement par virement : rien à saisir ici, le trésorier confirmera la réception.</span>
        </div>
      </div>

      <div className={styles.bottomBar}>
        <button
          className="btn-primary"
          onClick={handleConfirmer}
          disabled={saving || photoManquante}
        >
          {saving ? 'Confirmation...' : photoManquante ? 'Ajoutez la photo du chèque' : <>Confirmer l'encaissement <span aria-hidden="true">✓</span></>}
        </button>
      </div>
    </>
  )
}
