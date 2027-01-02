import type { StatutFacture } from '../types'

/** Une facture émise ou payée bloque la saisie du séjour, sauf pendant sa correction. */
export function factureVerrouille(statut?: StatutFacture | null, enCorrection = false): boolean {
  return !enCorrection && (statut === 'EMISE' || statut === 'PAYEE')
}
