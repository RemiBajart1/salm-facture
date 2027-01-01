import { describe, expect, it } from 'vitest'
import { statutAffiche } from '../statut'
import type { Sejour } from '../../types'

const libelle = (champs: Partial<Sejour>) => statutAffiche({ statut: 'PLANIFIE', dateArrivee: '2099-03-05', dateDepart: '2099-03-07', ...champs } as Sejour).libelle

describe('statutAffiche', () => {
  it('fait primer la facture sur la phase calculée', () => {
    expect(libelle({})).toBe('À venir')
    expect(libelle({ dateArrivee: '2000-01-01' })).toBe('En cours')
    expect(libelle({ dateArrivee: '2000-01-01', dateDepart: '2000-01-03' })).toBe('Terminé')
    expect(libelle({ factureStatut: 'EMISE' })).toBe('Facturé')
    expect(libelle({ factureStatut: 'PAYEE' })).toBe('Réglé')
    expect(libelle({ factureAnnulee: 'FAC-1' })).toBe('En correction')
    expect(libelle({ factureAnnulee: 'FAC-1', factureStatut: 'PROFORMA' })).toBe('Proforma')
    expect(libelle({ statut: 'ANNULE', factureStatut: 'PAYEE' })).toBe('Annulé')
  })
})
