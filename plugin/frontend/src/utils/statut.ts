import type { Sejour } from '../types'
import { phaseSejour, type Phase } from './dates'

export type CleStatut = 'NON_CONFIRME' | 'PLANIFIE' | 'EN_COURS' | 'TERMINE' | 'ANNULE' | 'PROFORMA' | 'FACTURE' | 'REGLE'

const PHASES: Record<Phase, { cle: CleStatut; libelle: string }> = {
  A_VENIR: { cle: 'PLANIFIE', libelle: 'À venir' },
  EN_COURS: { cle: 'EN_COURS', libelle: 'En cours' },
  PASSE: { cle: 'TERMINE', libelle: 'Terminé' },
}

/**
 * Statut affiché : la réservation (non confirmée, annulée), sinon la facture, sinon la phase du
 * séjour d'après ses dates.
 */
export function statutAffiche(sejour: Sejour): { cle: CleStatut; libelle: string } {
  if (sejour.statut === 'NON_CONFIRME') return { cle: 'NON_CONFIRME', libelle: 'Non confirmé' }
  if (sejour.statut === 'ANNULE') return { cle: 'ANNULE', libelle: 'Annulé' }
  if (sejour.factureStatut === 'PROFORMA') return { cle: 'PROFORMA', libelle: 'Proforma' }
  const phase = PHASES[phaseSejour(sejour)]
  if (sejour.factureAnnulee) return { cle: phase.cle, libelle: 'En correction' }
  if (sejour.factureStatut === 'PAYEE') return { cle: 'REGLE', libelle: 'Réglé' }
  if (sejour.factureStatut === 'EMISE') return { cle: 'FACTURE', libelle: 'Facturé' }
  return phase
}
