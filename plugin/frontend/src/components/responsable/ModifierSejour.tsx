import { phaseSejour } from '../../utils/dates'
import { useState } from 'react'
import styles from './SejourDetail.module.css'
import { ErrorBanner } from '../common/ErrorBanner'
import { sejourApi } from '../../services/api'
import { factureVerrouille } from '../../utils/facture'
import type { Facture, Sejour } from '../../types'

interface Props {
  sejour: Sejour
  facture: Facture | null
  /** Appelé quand la saisie peut commencer ; `invalidee` indique que la facture vient d'être invalidée. */
  onModifier: (invalidee: boolean) => void
}

/** Un séjour passé ou facturé se modifie par une réouverture explicite. */
export function ModifierSejour({ sejour, facture, onModifier }: Props) {
  const [error, setError] = useState<string | null>(null)
  const figee = factureVerrouille(facture?.statut)
  const reouverture = figee || phaseSejour(sejour) === 'PASSE'

  const modifier = async () => {
    setError(null)
    if (!reouverture) return onModifier(false)

    const message = figee
      ? `Réouvrir ce séjour ? La facture ${facture!.numero} sera annulée : une nouvelle facture, avec un nouveau numéro, devra être générée.`
      : 'Réouvrir ce séjour passé pour le modifier ?'
    if (!window.confirm(message)) return

    try {
      if (figee) await sejourApi.invaliderFacture(sejour.id)
      onModifier(figee)
    } catch {
      setError("Le séjour n'a pas pu être réouvert.")
    }
  }

  return (
    <>
      <button type="button" className={styles.headerBtn} onClick={modifier}>
        <span aria-hidden="true">{reouverture ? '🔓' : '✎'}</span>{reouverture ? ' Modification – réouvrir le séjour' : ' Modifier'}
      </button>
      {error && <ErrorBanner message={error} />}
    </>
  )
}
