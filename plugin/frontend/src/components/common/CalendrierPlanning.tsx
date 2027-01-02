import { Calendrier, type CaseJour, type EntreeLegende } from './Calendrier'
import styles from './Calendrier.module.css'
import { classeOccupation, LEGENDE_OCCUPATION } from './occupation'
import { sansGardien } from './SansGardien'
import { aujourdhui } from '../../utils/dates'
import { decrire, etatJour, symbole } from '../../utils/disponibilites'
import { libellesManques } from '../../utils/garde'
import type { ReservationGarde, Sejour } from '../../types'

const LEGENDE: EntreeLegende[] = [
  ...LEGENDE_OCCUPATION.filter((e) => e.libelle !== 'Indisponible'),
  { repere: '!', classe: styles.alerte!, libelle: 'Gardien manquant' },
  { repere: '✓', classe: '', libelle: 'Gardien prévu' },
  { repere: 'G', classe: styles.disponible!, libelle: 'Gardien disponible' },
]

export const couvreLeJour = (date: string, sejour: Sejour) => sejour.dateArrivee <= date && date <= sejour.dateDepart
export const disponibleLeJour = (date: string, r: ReservationGarde) =>
  r.arrivee.slice(0, 10) <= date && date <= r.depart.slice(0, 10)

/** Occupation de la maison et gardes d'un jour. */
export function casePlanning(date: string, sejours: Sejour[], reservations: ReservationGarde[]): CaseJour {
  const duJour = sejours.filter((s) => couvreLeJour(date, s))
  const etat = etatJour(date, duJour.map((s) => ({
    debut: s.dateArrivee, fin: s.dateDepart, etat: s.statut === 'NON_CONFIRME' ? 'ATTENTE' as const : 'RESERVE' as const,
  })))
  const alertes = duJour.flatMap((s) => (sansGardien(s) ? ['Pas encore de gardien'] : libellesManques(s)))
  const noms = duJour.flatMap((s) => s.gardiens?.map((g) => g.nom) ?? [])
  const disponibles = reservations.filter((r) => disponibleLeJour(date, r)).map((r) => r.nom)

  return {
    classe: [classeOccupation(etat), alertes.length ? styles.alerte : disponibles.length ? styles.disponible : ''].join(' ').trim(),
    repere: symbole(etat),
    // Un jour sans gardien où quelqu'un est disponible doit se voir : les deux repères s'ajoutent.
    coin: (alertes.length ? '!' : noms.length ? '✓' : '') + (disponibles.length ? 'G' : ''),
    description: [
      decrire(etat),
      ...new Set(alertes),
      ...(noms.length ? [`garde : ${noms.join(', ')}`] : []),
      ...(disponibles.length ? [`disponible : ${disponibles.join(', ')}`] : []),
    ].join(', '),
  }
}

export function CalendrierPlanning({ sejours, reservations, choisi, onChoisir }: {
  sejours: Sejour[]
  reservations: ReservationGarde[]
  choisi: string | null
  onChoisir: (date: string) => void
}) {
  return (
    <div className={styles.module} style={{ '--cal-accent': 'var(--forest)' } as React.CSSProperties}>
      <Calendrier jourCourant={aujourdhui()} legende={LEGENDE} choisi={choisi} onChoisir={onChoisir}
        jour={(date) => casePlanning(date, sejours, reservations)} />
    </div>
  )
}
