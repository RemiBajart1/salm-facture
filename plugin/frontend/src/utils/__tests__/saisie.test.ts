import { describe, it, expect } from 'vitest'
import { filtrerSaisie, lireMontant } from '../saisie'

describe('filtrerSaisie', () => {
  it.each([
    ['12', '12'],
    ['1a2', '12'],
    ['-5', '5'],
    ['1,5', '1'],
    ['12.5', '12'],
    ['2,', '2'],
    ['1e3', '13'],
    ['1 200', '1200'],
  ])('entier : « %s » donne « %s »', (brut, valeur) => {
    expect(filtrerSaisie(brut, 'entier').valeur).toBe(valeur)
  })

  it.each([
    ['12,50', '12,50', ''],
    ['0.88', '0.88', ''],
    ['1 234,50 €', '1234,50', ''],
    ['1.234,50', '1234,50', ''],
    ['-1.234,50', '1234,50', /négatif/],
    ['-50', '50', /négatif/],
    ['12,505', '12,50', /Deux chiffres/],
    ['1,2,3', '1,23', /seule virgule/],
    ['12x', '12', /Chiffres uniquement/],
  ])('montant : « %s » donne « %s »', (brut, valeur, message) => {
    const saisie = filtrerSaisie(brut, 'montant')
    expect(saisie.valeur).toBe(valeur)
    expect(saisie.erreur).toMatch(message || /^$/)
  })

  it('garde le format d’un numéro de téléphone', () => {
    expect(filtrerSaisie('+33 (0)6.12-34', 'telephone')).toEqual({ valeur: '+33 (0)6.12-34', erreur: '' })
    expect(filtrerSaisie('06 ab', 'telephone').valeur).toBe('06 ')
  })
})

describe('lireMontant', () => {
  it('lit une virgule ou un point', () => {
    expect(lireMontant('12,5')).toBe(12.5)
    expect(lireMontant('0')).toBe(0)
  })

  it.each(['', ',', '-1', 'abc'])('refuse « %s »', (texte) => {
    expect(lireMontant(texte)).toBeNull()
  })
})
