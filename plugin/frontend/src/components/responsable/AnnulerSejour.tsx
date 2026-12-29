import { useState } from 'react'
import styles from './Desktop.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { sejourApi } from '../../services/api'
import type { Facture, Sejour } from '../../types'

interface Props {
  sejour: Sejour
  facture: Facture | null
  /** Appelé après tout changement, pour recharger le détail. */
  onChange: () => void
}

/** Annulation d'une réservation confirmée, facturée à l'acompte ou à la base forfaitaire. */
export function AnnulerSejour({ sejour, facture, onChange }: Props) {
  const [ouvert, setOuvert]             = useState(false)
  const [facturation, setFacturation]   = useState<'ACOMPTE' | 'BASE'>('ACOMPTE')
  const [avecEnergie, setAvecEnergie]   = useState(false)
  const [envoyerEmail, setEnvoyerEmail] = useState(false)
  const [saving, setSaving]             = useState(false)
  const [error, setError]               = useState<string | null>(null)

  const annule = sejour.statut === 'ANNULE'
  const figee = facture?.statut === 'EMISE' || facture?.statut === 'PAYEE'
  if (sejour.statut === 'NON_CONFIRME' || sejour.annuleNonConfirme) return null
  // Un séjour déjà facturé se réouvre avant de pouvoir être annulé.
  if (figee && !annule) return null

  const reouvrir = async () => {
    if (!window.confirm(`La facture d'annulation ${facture!.numero} sera annulée : une nouvelle devra être établie. Continuer ?`)) return
    try {
      await sejourApi.invaliderFacture(sejour.id)
      onChange()
    } catch {
      setError("La facture n'a pas pu être annulée.")
    }
  }

  const confirmer = async () => {
    setSaving(true)
    setError(null)
    try {
      await sejourApi.annuler(sejour.id, { facturation, avecEnergie: facturation === 'BASE' && avecEnergie, envoyerEmail })
      setOuvert(false)
      onChange()
    } catch {
      setError("L'annulation n'a pas pu être enregistrée.")
    } finally {
      setSaving(false)
    }
  }

  return (
    <>
      {error && <ErrorBanner message={error} />}
      {figee ? (
        <button type="button" className={styles.tblEdit} onClick={reouvrir}>
          🔓 Modification – réouvrir la facture d'annulation
        </button>
      ) : !ouvert ? (
        <button type="button" className={styles.tblEdit} onClick={() => setOuvert(true)}>
          {annule ? "Établir la facture d'annulation" : 'Annuler la réservation'}
        </button>
      ) : (
        <fieldset>
          <legend>Facturation de l'annulation (sans suppléments ni taxe de séjour)</legend>
          <label>
            <input type="radio" name="facturation" checked={facturation === 'ACOMPTE'} onChange={() => setFacturation('ACOMPTE')} />
            {' '}Acompte seul
          </label><br />
          <label>
            <input type="radio" name="facturation" checked={facturation === 'BASE'} onChange={() => setFacturation('BASE')} />
            {' '}Base forfaitaire (annulation tardive)
          </label><br />
          {facturation === 'BASE' && (
            <><label>
              <input type="checkbox" checked={avecEnergie} onChange={(e) => setAvecEnergie(e.target.checked)} />
              {' '}Ajouter l'énergie
            </label><br /></>
          )}
          <label>
            <input type="checkbox" checked={envoyerEmail} onChange={(e) => setEnvoyerEmail(e.target.checked)} />
            {' '}Envoyer la facture au locataire
          </label><br />
          <button type="button" className="btn-primary" onClick={confirmer} disabled={saving}>
            {saving ? 'Annulation...' : "Confirmer l'annulation"}
          </button>
          <button type="button" className="btn-secondary" onClick={() => setOuvert(false)}>Fermer</button>
        </fieldset>
      )}
    </>
  )
}
