import { describe, it, expect } from 'vitest'
import {
  calculerHebergement,
  calculerTaxeSejour,
  calculerEnergie,
  formatEuros, prixForfaitReference
} from '../calcul'
import type { SejourCategorie, NuitEffectifs } from '../../types'

/* ── Helpers ── */
const cat = (id: string, prix: number, nbReelles: number): SejourCategorie => ({
  id,
  nom: `Cat ${id}`,
  prixNuit: prix,
  nbPrevues: nbReelles,
  nbReelles,
})

/* ── Tests hébergement §4.1 ── */
const nuits = (...effectifs: Record<string, number>[]): NuitEffectifs[] =>
  effectifs.map((e, i) => ({
    date: `2027-01-0${i + 2}`,
    nbAdultes: 0,
    nbEnfants: 0,
    categories: Object.entries(e).map(([categorieId, nb]) => ({ categorieId, nb })),
  }))

describe('calculerHebergement', () => {
  it('applique le minimum nuit par nuit (35 puis 47 personnes)', () => {
    const result = calculerHebergement([cat('1', 18, 0)], nuits({ '1': 35 }, { '1': 47 }), 40, 18)
    expect(result.details.map((d) => d.montantFacture)).toEqual([720, 846])
    expect(result.details.map((d) => d.forfait)).toEqual([true, false])
    expect(result.montantTotal).toBe(1566)
  })

  it('facture le réel en multi-tarifs au-dessus du minimum', () => {
    const result = calculerHebergement([cat('1', 18, 0), cat('2', 15, 0)], nuits({ '1': 30, '2': 20 }), 40, 18)
    expect(result.montantTotal).toBe(840)
  })

  it('utilise le prix de référence pour le forfait', () => {
    const result = calculerHebergement([cat('1', 18, 0), cat('2', 15, 0)], nuits({ '1': 15, '2': 8 }), 40, 15)
    expect(result.montantTotal).toBe(600)
  })

  it('ignore la présence journée dans le minimum', () => {
    const journee = { ...cat('4', 8, 0), nom: 'Présence journée sans nuitée (par jour)' }
    const result = calculerHebergement([cat('1', 18, 0), journee], nuits({ '1': 35, '4': 10 }), 40, 18)
    expect(result.details[0].totalReel).toBe(35)
    expect(result.montantTotal).toBe(720)
  })
})

/* ── Tests taxe de séjour §4.3 ── */
describe('calculerTaxeSejour', () => {
  it('82 nuitées × 0.88 = 72.16 €', () => {
    expect(calculerTaxeSejour(82)).toBeCloseTo(72.16, 2)
  })

  it('0 adultes → 0 €', () => {
    expect(calculerTaxeSejour(0)).toBe(0)
  })

  it('taux personnalisé', () => {
    expect(calculerTaxeSejour(30, 1.0)).toBe(30)
  })
})

/* ── Tests énergie §4.2 ── */
describe('calculerEnergie', () => {
  it('7 nuits → min(7, 2) × 80 = 160 €', () => {
    expect(calculerEnergie(7)).toBe(160)
  })

  it('1 nuit → min(1, 2) × 80 = 80 €', () => {
    expect(calculerEnergie(1)).toBe(80)
  })

  it('0 nuit → 0 €', () => {
    expect(calculerEnergie(0)).toBe(0)
  })
})

/* ── Tests formatEuros ── */
describe('formatEuros', () => {
  it('formate correctement un montant entier', () => {
    const result = formatEuros(720)
    expect(result).toContain('720')
    expect(result).toContain('€')
  })

  it('formate correctement un montant décimal', () => {
    const result = formatEuros(135.52)
    expect(result).toContain('135')
    expect(result).toContain('52')
  })
})

describe('prixForfaitReference', () => {
  const categories = [{ tarifPersonneId: '2', prixNuit: 15 }, { tarifPersonneId: '1', prixNuit: 18 }]

  it('retient la catégorie choisie', () => {
    expect(prixForfaitReference(categories, '2')).toBe(15)
  })

  it('retombe sur le tarif plein si la référence manque', () => {
    expect(prixForfaitReference(categories, null)).toBe(18)
  })
})
