import { useEffect, useState } from 'react'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { messageRefus, sejourApi } from '../../services/api'
import { factureVerrouille } from '../../utils/facture'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'
import type { GardienStep } from '../../pages/GardienPage'

interface Props {
  onNavigate: (step: GardienStep) => void
  sejourId?: string
}

/** G1 — Vérification de l'adresse de facturation avant la saisie */
export function SaisieCoordonnees({ onNavigate, sejourId }: Props) {
  const { sejour, loading, error } = useSejourByIdOrCurrent(sejourId)
  const [adresse, setAdresse] = useState('')
  const [locked, setLocked] = useState(false)
  const [saving, setSaving] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)

  useEffect(() => {
    if (!sejour) return
    setAdresse(sejour.adresseLocataire ?? '')
    sejourApi.getFacture(sejour.id)
      .then((f) => setLocked(factureVerrouille(f.statut, f.correctionOuverte)))
      .catch(() => setLocked(false))
    // Seul un changement de séjour réinitialise la saisie en cours.
  }, [sejour?.id])

  if (loading) return <LoadingSpinner message="Chargement du séjour..." />
  if (error) return <ErrorBanner message={error} />
  if (!sejour) return null

  const suivant = async () => {
    const saisie = adresse.trim()
    // Rien à enregistrer si la facture est établie ou l'adresse inchangée.
    if (locked || saisie === (sejour.adresseLocataire ?? '')) return onNavigate('personnes')
    setSaving(true)
    setSaveError(null)
    try {
      await sejourApi.patchCoordonnees(sejour.id, saisie)
      onNavigate('personnes')
    } catch (err) {
      console.error('Erreur sauvegarde adresse:', err)
      setSaveError(messageRefus(err, [400, 403, 409]) ?? "L'adresse n'a pas été enregistrée, veuillez réessayer.")
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      <div className={styles.scrollArea}>
        {saveError && <ErrorBanner message={saveError} onDismiss={() => setSaveError(null)} />}
        <div className={styles.card}>
          <h2 className={styles.cardTitle}>Facture adressée à</h2>
          <p><strong>{sejour.nomLocataire}</strong></p>
          {sejour.emailLocataire && <p>{sejour.emailLocataire}</p>}
          <div className={styles.formGroup}>
            <label className={styles.formLabel} htmlFor="adresse-facturation">Adresse de facturation</label>
            <textarea
              id="adresse-facturation"
              className={styles.formInput}
              rows={3}
              maxLength={500}
              autoComplete="street-address"
              value={adresse}
              readOnly={locked}
              onChange={(e) => setAdresse(e.target.value)}
            />
          </div>
          <p>Le nom ou l'e-mail sont faux ? Prévenez le responsable location.</p>
        </div>
        {locked && (
          <div className={styles.infoBox}>
            <span aria-hidden="true">🔒</span>
            <span>La facture est établie : l'adresse n'est plus modifiable.</span>
          </div>
        )}
        {!adresse.trim() && !locked && (
          <div className={styles.warnBox}>
            <span aria-hidden="true">⚠️</span>
            <span>Une facture doit porter une adresse : demandez-la au locataire.</span>
          </div>
        )}
      </div>

      <div className={styles.bottomBar}>
        <button type="button" className="btn-primary" onClick={suivant} disabled={saving}>
          {saving ? 'Enregistrement...' : <>Suivant — Participants <span aria-hidden="true">→</span></>}
        </button>
      </div>
    </>
  )
}
