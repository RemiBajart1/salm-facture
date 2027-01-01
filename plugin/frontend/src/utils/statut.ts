import type { Sejour, StatutSejour } from '../types'

const LIBELLES: Record<StatutSejour, string> = {
  NON_CONFIRME: 'Non confirmé',
  PLANIFIE: 'Planifié',
  EN_COURS: 'En cours',
  TERMINE: 'Terminé',
  ANNULE: 'Annulé',
}

export type CleStatut = StatutSejour | 'PROFORMA' | 'FACTURE' | 'REGLE'

/**
 * Statut affiché : la facture prime sur le statut enregistré du séjour, qui reste « Planifié »
 * après facturation.
 */
export function statutAffiche(sejour: Sejour): { cle: CleStatut; libelle: string } {
  if (sejour.statut !== 'ANNULE') {
    if (sejour.factureAnnulee) return { cle: sejour.statut, libelle: 'En correction' }
    if (sejour.factureStatut === 'PAYEE') return { cle: 'REGLE', libelle: 'Réglé' }
    if (sejour.factureStatut === 'PROFORMA') return { cle: 'PROFORMA', libelle: 'Proforma' }
    if (sejour.factureStatut === 'EMISE') return { cle: 'FACTURE', libelle: 'Facturé' }
  }
  return { cle: sejour.statut, libelle: LIBELLES[sejour.statut] ?? sejour.statut }
}
