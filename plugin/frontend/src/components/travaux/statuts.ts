import type { StatutReponse, StatutTravail } from '../../types'

export const STATUTS_REPONSE: Record<StatutReponse, string> = {
  EN_COURS: 'En cours',
  A_SUIVRE: 'À suivre',
  RESOLU:   'Résolu',
}

export const STATUTS: Record<StatutTravail, string> = { NOUVEAU: 'Nouveau', ...STATUTS_REPONSE }
