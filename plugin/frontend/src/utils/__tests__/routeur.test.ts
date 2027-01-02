import { HashRouter, MemoryRouter } from 'react-router'
import { describe, expect, it } from 'vitest'
import { choisirRouteur } from '../routeur'

describe('choisirRouteur', () => {
  it('garde la navigation en mémoire dans une page du site', () => {
    expect(choisirRouteur('1')).toBe(MemoryRouter)
  })

  it('utilise l\'adresse dans l\'administration', () => {
    expect(choisirRouteur(undefined)).toBe(HashRouter)
  })
})
