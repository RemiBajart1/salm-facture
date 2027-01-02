import styles from './SansGardien.module.css'
import { aujourdhui } from '../../utils/dates'
import type { Sejour } from '../../types'

/** Séjour confirmé, en cours ou à venir, que personne n'a pris. */
export const sansGardien = (s: Sejour) =>
  s.statut !== 'NON_CONFIRME' && s.statut !== 'ANNULE' && s.dateDepart >= aujourdhui() && s.gardiens?.length === 0

export function SansGardien() {
  return <strong className={styles.badge}><span aria-hidden="true">⚠ </span>Pas encore de gardien</strong>
}
