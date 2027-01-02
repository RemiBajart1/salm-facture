import type { Sejour } from '../types'

/** Date locale du jour, AAAA-MM-JJ. */
export const aujourdhui = () => new Date().toLocaleDateString('sv-SE')

export const formatDateCourt = (d: string) =>
  new Date(d).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' })

export type Phase = 'A_VENIR' | 'EN_COURS' | 'PASSE'

/** La phase d'un séjour se déduit de ses dates : elle n'est jamais enregistrée. */
export function phaseSejour({ dateArrivee, dateDepart }: Pick<Sejour, 'dateArrivee' | 'dateDepart'>): Phase {
  const jour = aujourdhui()
  if (dateArrivee > jour) return 'A_VENIR'
  return dateDepart < jour ? 'PASSE' : 'EN_COURS'
}
