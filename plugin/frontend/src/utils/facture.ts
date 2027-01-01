import type { Facture, StatutFacture } from '../types'

/** Une proforma envoyée, une facture émise ou payée bloquent la saisie du séjour. */
export function factureVerrouille(statut?: StatutFacture | Facture['statut'] | null): boolean {
  return statut === 'PROFORMA' || statut === 'EMISE' || statut === 'PAYEE'
}
