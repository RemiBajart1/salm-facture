import { messageRefus } from '../../services/api'
import { useState, useEffect } from 'react'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { PhotosCheque } from '../common/PhotosCheque'
import { sejourApi } from '../../services/api'
import { formatEuros } from '../../utils/calcul'
import { factureVerrouille } from '../../utils/facture'
import type { LigneSejour, Facture, Paiement } from '../../types'
import type { GardienStep } from '../../pages/GardienPage'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'

interface RecapitulatifProps {
  onNavigate: (step: GardienStep) => void
  onFactureGenerated?: (facture: Facture) => void
  sejourId?: string
}

/** G4 — Récapitulatif de la facture avant envoi */
export function Recapitulatif({ onNavigate, onFactureGenerated, sejourId }: RecapitulatifProps) {
  const { sejour } = useSejourByIdOrCurrent(sejourId)
  const [lignes, setLignes] = useState<LigneSejour[]>([])
  const [paiements, setPaiements] = useState<Paiement[]>([])
  const encaisse = paiements.reduce((s, p) => s + p.montant, 0)
  const [facture, setFacture] = useState<Facture | null>(null)
  const [annoncerEnvoi, setAnnoncerEnvoi] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [sending, setSending] = useState(false)
  const [sendError, setSendError] = useState<string | null>(null)

  useEffect(() => {
    if (!sejour) return
    Promise.all([
      sejourApi.getLignes(sejour.id),
      sejourApi.getFacture(sejour.id).catch(() => null),
      sejourApi.getPaiements(sejour.id),
    ])
      .then(([lignesData, factureData, paiements]) => {
        setPaiements(paiements)
        setLignes(lignesData)
        setFacture(factureData)
      })
      .catch((err) => {
        console.error('Erreur chargement facture:', err)
        setError('Impossible de charger la facture')
      })
      .finally(() => setLoading(false))
  }, [sejour])

  if (loading) return <LoadingSpinner message="Calcul de la facture..." />
  if (error) return <ErrorBanner message={error} />

  const lignesHeberg = lignes.filter((l) => l.typeLigne === 'HEBERGEMENT')
  const lignesEnergie = lignes.filter((l) => l.typeLigne === 'ENERGIE')
  const lignesTaxe = lignes.filter((l) => l.typeLigne === 'TAXE_SEJOUR')
  const lignesSuppl = lignes.filter(
    (l) => l.typeLigne === 'SUPPLEMENT' || l.typeLigne === 'LIBRE',
  )

  const total = lignes.reduce((s, l) => s + l.montant, 0)

  const etablir = async (envoyerEmail: boolean) => {
    if (!sejour) return
    setSending(true)
    setSendError(null)
    try {
      const proforma = await sejourApi.generateFacture(sejour.id, envoyerEmail)
      onFactureGenerated?.(proforma)
      // Relecture : elle apporte le lien vers le PDF.
      const relue = await sejourApi.getFacture(sejour.id).catch(() => proforma)
      setFacture({ ...relue, emailEnvoye: proforma.emailEnvoye })
      setAnnoncerEnvoi(envoyerEmail)
    } catch (err) {
      console.error('Erreur génération proforma:', err)
      setSendError(messageRefus(err) ?? "La facture proforma n'a pas pu être établie.")
    } finally {
      setSending(false)
    }
  }

  const handleInvalider = async () => {
    if (!sejour) return
    const ancienne = facture?.proformaAncienne
      ? 'Attention : la proforma a été établie il y a plus de 4 heures, le locataire a pu la régler ou la transmettre.\n\n'
      : ''
    const confirmed = window.confirm(
      `${ancienne}Annuler la facture proforma ?\n\nLa saisie sera débloquée et une nouvelle proforma devra être établie.`,
    )
    if (!confirmed) return
    setSending(true)
    setSendError(null)
    try {
      await sejourApi.invaliderFacture(sejour.id)
      onNavigate('personnes')
    } catch (err) {
      console.error('Erreur invalidation facture:', err)
      setSendError("Une erreur est survenue lors de l'annulation de la proforma.")
    } finally {
      setSending(false)
    }
  }

  return (
    <>
      <div className={styles.scrollArea}>
        {sendError && <ErrorBanner message={sendError} onDismiss={() => setSendError(null)} />}

        {/* Hébergement + énergies + taxe */}
        <div className={styles.card}>
          <h2 className={styles.cardTitle}>Hébergement</h2>
          {[...lignesHeberg, ...lignesEnergie, ...lignesTaxe].map((ligne) => (
            <div key={ligne.id} className={styles.recapLine}>
              <span className={styles.recapLbl}>{ligne.designation}</span>
              <span className={styles.recapVal}>{formatEuros(ligne.montant)}</span>
            </div>
          ))}
        </div>

        {/* Suppléments */}
        {lignesSuppl.length > 0 && (
          <div className={styles.card}>
            <h2 className={styles.cardTitle}>Suppléments</h2>
            {lignesSuppl.map((ligne) => (
              <div key={ligne.id} className={styles.recapLine}>
                <span
                  className={styles.recapLbl}
                  style={{ display: 'flex', alignItems: 'center', gap: 6 }}
                >
                  {ligne.quantite > 1 ? `${ligne.quantite} × ` : ''}{ligne.designation}
                  {ligne.statut === 'A_CONFIRMER' && (
                    <span className={styles.warnBadge}><span aria-hidden="true">⚠</span> À confirmer</span>
                  )}
                </span>
                <span className={styles.recapVal}>{formatEuros(ligne.montant)}</span>
              </div>
            ))}
          </div>
        )}

        {/* Total */}
        <div className={styles.calcCard}>
          <div className={`${styles.recapLine} ${styles.recapLineTotal}`}>
            <span>TOTAL DÛ</span>
            <span>{formatEuros(total)}</span>
          </div>
          {encaisse > 0 && (
            <>
              <div className={styles.recapLine}>
                <span>Déjà réglé</span>
                <span>{formatEuros(encaisse)}</span>
              </div>
              <div className={styles.recapLine}>
                <strong>{total - encaisse < -0.005 ? 'Trop-perçu à rembourser' : 'Reste à payer'}</strong>
                <strong>{formatEuros(Math.abs(total - encaisse))}</strong>
              </div>
            </>
          )}
        </div>

        {sejour && paiements.filter((p) => p.nbPhotos).map((p) => (
          <PhotosCheque key={p.id} sejourId={sejour.id} paiementId={p.id} />
        ))}

        {!facture && sejour?.emailLocataire && (
          <div className={styles.infoBox}>
            <span aria-hidden="true">📬</span>
            <span>La facture proforma sera envoyée à <strong>{sejour.emailLocataire}</strong>.</span>
          </div>
        )}
        {annoncerEnvoi && facture && (
          <output className={facture.emailEnvoye ? styles.infoBox : styles.warnBox}>
            <span aria-hidden="true">📬</span>
            <span>
              {facture.emailEnvoye
                ? `Proforma envoyée à ${sejour?.emailLocataire}.`
                : "La proforma est établie, mais l'e-mail n'a pas pu être envoyé."}
            </span>
          </output>
        )}
        {facture?.pdfUrl && factureVerrouille(facture.statut) && (
          <a className={styles.libreBtn} href={facture.pdfUrl} target="_blank" rel="noreferrer">
            <span aria-hidden="true">⬇️</span> Ouvrir {facture.statut === 'PROFORMA' ? 'la proforma' : 'la facture'} {facture.numero}
            {' '}<span className="sr-only">(nouvel onglet)</span>
          </a>
        )}
      </div>

      <div className={styles.bottomBar}>
        {facture?.statut === 'PROFORMA' ? (
          <>
            <div className={styles.infoBox} style={{ margin: 0 }}>
              <span aria-hidden="true">🕓</span>
              <span>
                Proforma <strong>{facture.numero}</strong> en attente de règlement. Pour un virement,
                le trésorier confirmera la réception.
              </span>
            </div>
            <button className="btn-primary" onClick={() => onNavigate('encaissement')} disabled={sending}>
              Encaisser (chèque ou espèces)
            </button>
            <button
              className="btn-secondary"
              style={{ color: 'var(--red)', borderColor: 'var(--red)' }}
              onClick={handleInvalider}
              disabled={sending}
            >
              {sending ? 'Annulation...' : 'Annuler la proforma pour modifier'}
            </button>
          </>
        ) : factureVerrouille(facture?.statut) ? (
          <div className={styles.infoBox} style={{ margin: 0 }}>
            <span aria-hidden="true">🔒</span>
            <span>
              Facture <strong>{facture?.statut === 'PAYEE' ? 'réglée' : 'émise'}</strong> — aucune modification possible.
            </span>
          </div>
        ) : (
          <>
            <button className="btn-primary" onClick={() => etablir(true)} disabled={sending}>
              {sending ? 'Envoi en cours...' : 'Envoyer la facture proforma'}
            </button>
            <button className="btn-secondary" onClick={() => etablir(false)} disabled={sending}>
              Établir sans envoyer
            </button>
          </>
        )}
      </div>
    </>
  )
}
