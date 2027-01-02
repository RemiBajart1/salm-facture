import type { StatutReponse, StatutTravail } from '../../types'

export const STATUTS_REPONSE: Record<StatutReponse, string> = {
  EN_COURS: 'En cours',
  A_SUIVRE: 'À suivre',
  RESOLU:   'Résolu',
}

export const STATUTS: Record<StatutTravail, string> = { NOUVEAU: 'Nouveau', ...STATUTS_REPONSE }

/** Libellé complet d'un lieu : le nom de la pièce seul serait ambigu d'un étage à l'autre. */
export const lieu = (categorie: string, piece: string) => `${categorie} / ${piece}`

export const messagePhotos = (nonEnvoyees: number) =>
  nonEnvoyees ? `${nonEnvoyees} photo(s) non envoyée(s) : ajoutez-les depuis la fiche du signalement.` : ''
