import { useEffect, useState } from 'react'
import styles from './Gardien.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ChampNombre } from '../common/ChampNombre'
import { messageRefus, sejourApi } from '../../services/api'
import { factureVerrouille } from '../../utils/facture'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'
import type { GardienStep } from '../../pages/GardienPage'
import type { CoordonneesLocataire, Sejour } from '../../types'

const VIDE: CoordonneesLocataire = { adresse: '', codePostal: '', ville: '', telephone: '' }

const depuis = (s: Sejour): CoordonneesLocataire => ({
  adresse: s.adresseLocataire ?? '',
  codePostal: s.codePostalLocataire ?? '',
  ville: s.villeLocataire ?? '',
  telephone: s.telephoneLocataire ?? '',
})

interface Props {
  onNavigate: (step: GardienStep) => void
  sejourId?: string
}

/** G1 — Vérification des coordonnées de facturation avant la saisie */
export function SaisieCoordonnees({ onNavigate, sejourId }: Props) {
  const { sejour, loading, error } = useSejourByIdOrCurrent(sejourId)
  const [saisie, setSaisie] = useState<CoordonneesLocataire>(VIDE)
  const [locked, setLocked] = useState(false)
  const [saving, setSaving] = useState(false)
  const [saveError, setSaveError] = useState<string | null>(null)

  useEffect(() => {
    if (!sejour) return
    setSaisie(depuis(sejour))
    sejourApi.getFacture(sejour.id)
      .then((f) => setLocked(factureVerrouille(f.statut, f.correctionOuverte)))
      .catch(() => setLocked(false))
    // Seul un changement de séjour réinitialise la saisie en cours.
  }, [sejour?.id])

  if (loading) return <LoadingSpinner message="Chargement du séjour..." />
  if (error) return <ErrorBanner message={error} />
  if (!sejour) return null

  const modifier = (champ: keyof CoordonneesLocataire) => (valeur: string) =>
    setSaisie((prec) => ({ ...prec, [champ]: valeur }))

  const suivant = async () => {
    const envoi = Object.fromEntries(
      Object.entries(saisie).map(([champ, valeur]) => [champ, valeur.trim()]),
    ) as unknown as CoordonneesLocataire
    const initiales = depuis(sejour)
    const inchangees = (Object.keys(envoi) as (keyof CoordonneesLocataire)[]).every((c) => envoi[c] === initiales[c])
    // Rien à enregistrer si la facture est établie ou les coordonnées inchangées.
    if (locked || inchangees) return onNavigate('personnes')
    setSaving(true)
    setSaveError(null)
    try {
      await sejourApi.patchCoordonnees(sejour.id, envoi)
      onNavigate('personnes')
    } catch (err) {
      console.error('Erreur sauvegarde coordonnées:', err)
      setSaveError(messageRefus(err, [400, 403, 409]) ?? "Les coordonnées n'ont pas été enregistrées, veuillez réessayer.")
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
              rows={2}
              maxLength={500}
              autoComplete="street-address"
              value={saisie.adresse}
              readOnly={locked}
              onChange={(e) => modifier('adresse')(e.target.value)}
            />
          </div>
          <div className={styles.formGroup}>
            <label className={styles.formLabel} htmlFor="code-postal">Code postal</label>
            <input
              id="code-postal"
              className={styles.formInput}
              type="text"
              maxLength={10}
              autoComplete="postal-code"
              value={saisie.codePostal}
              readOnly={locked}
              onChange={(e) => modifier('codePostal')(e.target.value)}
            />
          </div>
          <div className={styles.formGroup}>
            <label className={styles.formLabel} htmlFor="ville">Ville</label>
            <input
              id="ville"
              className={styles.formInput}
              type="text"
              maxLength={100}
              autoComplete="address-level2"
              value={saisie.ville}
              readOnly={locked}
              onChange={(e) => modifier('ville')(e.target.value)}
            />
          </div>
          <div className={styles.formGroup}>
            <label className={styles.formLabel} htmlFor="telephone">Téléphone</label>
            <ChampNombre
              format="telephone"
              id="telephone"
              className={styles.formInput}
              maxLength={50}
              autoComplete="tel"
              value={saisie.telephone}
              readOnly={locked}
              onChange={modifier('telephone')}
            />
          </div>
          <p>Le nom ou l'e-mail sont faux ? Prévenez le responsable location.</p>
        </div>
        {locked && (
          <div className={styles.infoBox}>
            <span aria-hidden="true">🔒</span>
            <span>La facture est établie : les coordonnées ne sont plus modifiables.</span>
          </div>
        )}
        {!saisie.adresse.trim() && !locked && (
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
