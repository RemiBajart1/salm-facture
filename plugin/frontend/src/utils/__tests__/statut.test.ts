import { describe, expect, it } from 'vitest'
import { statutAffiche } from '../statut'
import type { Sejour } from '../../types'

const libelle = (champs: Partial<Sejour>) => statutAffiche({ statut: 'PLANIFIE', ...champs } as Sejour).libelle

describe('statutAffiche', () => {
  it('fait primer la facture sur le statut enregistré', () => {
    expect(libelle({})).toBe('Planifié')
    expect(libelle({ factureStatut: 'EMISE' })).toBe('Facturé')
    expect(libelle({ factureStatut: 'PAYEE' })).toBe('Réglé')
    expect(libelle({ factureAnnulee: 'FAC-1' })).toBe('En correction')
    expect(libelle({ factureAnnulee: 'FAC-1', factureStatut: 'PROFORMA' })).toBe('Proforma')
    expect(libelle({ statut: 'ANNULE', factureStatut: 'PAYEE' })).toBe('Annulé')
  })
})
