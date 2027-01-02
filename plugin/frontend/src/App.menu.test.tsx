import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it } from 'vitest'
import { App } from './App'
import { AuthProvider } from './contexts/AuthContext'

const ouvrir = (url: string, roles: string[]) => {
  window.locagestConfig = { apiBase: '/wp-json/locagest/v1', token: 't', roles }
  render(
    <MemoryRouter initialEntries={[url]}>
      <AuthProvider><App /></AuthProvider>
    </MemoryRouter>,
  )
}

describe('liens directs du menu', () => {
  afterEach(() => { delete window.locagestConfig })

  it("ouvre le sous-onglet de configuration demandé", async () => {
    ouvrir('/configuration?onglet=general', ['locagest_resp_location', 'locagest_tresorier'])

    const onglet = await screen.findByRole('button', { name: 'Général' })
    expect(onglet.getAttribute('aria-current')).toBe('page')
  })

  it("ne propose au resp. location que le bon de réservation", async () => {
    ouvrir('/configuration?onglet=tarifs', ['locagest_resp_location'])

    const onglet = await screen.findByRole('button', { name: 'Bon de réservation' })
    expect(onglet.getAttribute('aria-current')).toBe('page')
    expect(screen.queryByRole('button', { name: 'Tarifs / personne' })).toBeNull()
  })

  it("ne propose à l'administrateur que la checklist et les pièces", async () => {
    ouvrir('/configuration', ['locagest_administrateur'])

    expect(await screen.findByRole('button', { name: 'Checklist' })).toBeTruthy()
    expect(screen.getByRole('button', { name: 'Pièces' })).toBeTruthy()
    expect(screen.queryByRole('button', { name: 'Données facturation' })).toBeNull()
  })
})
