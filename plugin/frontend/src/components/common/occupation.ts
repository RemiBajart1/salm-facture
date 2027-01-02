import styles from './Calendrier.module.css'
import type { EntreeLegende } from './Calendrier'
import type { EtatJour } from '../../utils/disponibilites'

/** Apparence d'un jour selon l'occupation de la maison. */
export function classeOccupation({ type, attente }: EtatJour): string {
  const parType = {
    LIBRE: '', INDISPONIBLE: styles.indisponible, RESERVE: styles.reserve, ATTENTE: '', JOURNEE: styles.reserve,
    ARRIVEE: styles.arrivee, DEPART: styles.depart,
  }
  return [parType[type], attente ? styles.attente : ''].filter(Boolean).join(' ')
}

export const LEGENDE_OCCUPATION: EntreeLegende[] = [
  { repere: '12', classe: '', libelle: 'Libre' },
  { repere: '✕', classe: styles.reserve!, libelle: 'Réservé' },
  { repere: '?', classe: styles.attente!, libelle: 'En attente' },
  { repere: '–', classe: styles.indisponible!, libelle: 'Indisponible' },
  { repere: 'arr.', classe: styles.arrivee!, libelle: 'Arrivée d’un groupe' },
  { repere: 'dép.', classe: styles.depart!, libelle: 'Départ d’un groupe' },
]
