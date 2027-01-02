export type EtatOccupation = 'RESERVE' | 'ATTENTE' | 'INDISPONIBLE'

export interface Occupation {
  debut: string
  fin: string
  etat: EtatOccupation
}

export interface EtatJour {
  type: 'LIBRE' | 'INDISPONIBLE' | 'RESERVE' | 'ATTENTE' | 'JOURNEE' | 'ARRIVEE' | 'DEPART'
  /** Vrai si le jour, ou la demi-journée, n'est retenu que par une demande non confirmée */
  attente: boolean
}

/** État d'une date (AAAA-MM-JJ). Un départ et une arrivée le même jour se partagent la journée. */
export function etatJour(jour: string, occupations: Occupation[]): EtatJour {
  const du = occupations.filter((o) => o.debut <= jour && jour <= o.fin)
  if (du.some((o) => o.etat === 'INDISPONIBLE')) return { type: 'INDISPONIBLE', attente: false }
  if (du.length === 0) return { type: 'LIBRE', attente: false }

  const attente = du.every((o) => o.etat === 'ATTENTE')
  const journee = du.some((o) => o.debut === o.fin)
  if (journee) return { type: 'JOURNEE', attente }

  const entier = du.some((o) => o.debut < jour && jour < o.fin)
  const arrivee = du.some((o) => o.debut === jour)
  const depart = du.some((o) => o.fin === jour)
  if (entier || (arrivee && depart)) return { type: attente ? 'ATTENTE' : 'RESERVE', attente }
  return { type: arrivee ? 'ARRIVEE' : 'DEPART', attente }
}

const DESCRIPTIONS: Record<EtatJour['type'], (attente: boolean) => string> = {
  LIBRE: () => 'libre',
  INDISPONIBLE: () => 'indisponible',
  RESERVE: () => 'réservé',
  ATTENTE: () => 'en attente',
  JOURNEE: (a) => (a ? 'en attente pour la journée' : 'réservé la journée'),
  ARRIVEE: (a) => (a ? 'libre le matin, arrivée d’un groupe en attente' : 'libre le matin, arrivée d’un groupe'),
  DEPART: (a) => (a ? 'départ d’un groupe en attente, libre à partir de midi' : 'départ d’un groupe, libre à partir de midi'),
}

export const decrire = ({ type, attente }: EtatJour) => DESCRIPTIONS[type](attente)

/** Repère visible sous le numéro du jour : l'état ne repose jamais sur la seule couleur. */
export function symbole({ type, attente }: EtatJour): string {
  switch (type) {
    case 'LIBRE': return ''
    case 'INDISPONIBLE': return '–'
    case 'RESERVE': return '✕'
    case 'ATTENTE': return '?'
    case 'JOURNEE': return attente ? '? jour' : '✕ jour'
    case 'ARRIVEE': return attente ? 'arr. ?' : 'arr.'
    case 'DEPART': return attente ? 'dép. ?' : 'dép.'
  }
}

/** Premier jour du mois, `decalage` mois après celui de `jour`. */
export function moisApres(jour: string, decalage: number): Date {
  const [annee, mois] = jour.split('-').map(Number)
  return new Date(annee!, mois! - 1 + decalage, 1)
}

export const enDate = (d: Date) => d.toLocaleDateString('sv-SE')
