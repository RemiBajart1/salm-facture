import { formatDateCourt } from './dates'
import type { Creneau, Proposition, Sejour } from '../types'

/** « 05/03/2027 à 18:00 » à partir de « 2027-03-05 18:00 ». */
export const formatInstant = (instant: string) => `${formatDateCourt(instant.slice(0, 10))} à ${instant.slice(11, 16)}`

export const formatCreneau = (c: Creneau) => `du ${formatInstant(c.arrivee)} au ${formatInstant(c.depart)}`

export function libellesManques(sejour: Pick<Sejour, 'manques'>): string[] {
  return [
    ...(sejour.manques?.arrivee ? ["Pas de gardien à l'arrivée"] : []),
    ...(sejour.manques?.depart ? ['Pas de gardien au départ'] : []),
  ]
}

export function libelleProposition(p: Proposition): string {
  const hors = !p.couvreArrivee && !p.couvreDepart ? "l'arrivée et le départ" : !p.couvreArrivee ? "l'arrivée" : !p.couvreDepart ? 'le départ' : null
  return `${p.nom} s'est proposé${hors ? ` (attention : horaires n'incluant pas ${hors})` : ''}`
}

/** Rappel affiché pendant la saisie d'horaires qui ne couvrent pas tout le séjour. */
export function rappelPresence(c: Creneau, sejour: Sejour): string | null {
  // Sans heure du groupe, seul le jour compte.
  const couvre = (date: string, heure?: string | null) => heure
    ? c.arrivee <= `${date} ${heure.slice(0, 5)}` && `${date} ${heure.slice(0, 5)}` <= c.depart
    : c.arrivee.slice(0, 10) <= date && date <= c.depart.slice(0, 10)
  const arrivee = couvre(sejour.dateArrivee, sejour.heureArriveePrevue)
  const depart = couvre(sejour.dateDepart, sejour.heureDepartPrevu)
  if (arrivee && depart) return null
  const moment = !arrivee && !depart ? "l'arrivée et le départ" : !arrivee ? "l'arrivée" : 'le départ'
  return `Attention, il faudra un autre gardien pour ${moment}.`
}
