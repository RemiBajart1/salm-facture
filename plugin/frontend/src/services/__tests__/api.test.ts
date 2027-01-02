import { describe, it, expect } from 'vitest'
import { sejourApi } from '../api'

describe('sejourApi', () => {
  describe('ouvrirCorrection', () => {
    it('ouvre puis abandonne la correction de la facture', async () => {
      await sejourApi.ouvrirCorrection('1')
      expect((await sejourApi.getFacture('1')).correctionOuverte).toBe(true)
      await sejourApi.abandonnerCorrection('1')
      expect((await sejourApi.getFacture('1')).correctionOuverte).toBe(false)
    })
  })

  describe('list', () => {
    it('retourne une liste paginée de séjours', async () => {
      const result = await sejourApi.list()
      expect(result.content).toBeDefined()
      expect(result.content.length).toBeGreaterThan(0)
      expect(result.totalElements).toBeGreaterThan(0)
    })

    it('supporte le filtre actif', async () => {
      const result = await sejourApi.list(undefined, 0, 20, { actif: true })
      const today = new Date().toISOString().slice(0, 10)
      result.content.forEach((s) => {
        expect(s.dateDepart >= today).toBe(true)
      })
    })

    it('supporte le tri ascendant', async () => {
      const result = await sejourApi.list(undefined, 0, 20, { sort: 'asc' })
      const dates = result.content.map((s) => s.dateArrivee)
      const sorted = [...dates].sort()
      expect(dates).toEqual(sorted)
    })
  })
})
