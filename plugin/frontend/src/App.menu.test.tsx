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

  it("ouvre l'onglet demandé d'un second rôle", async () => {
    ouvrir('/admin?onglet=config', ['locagest_resp_location', 'locagest_tresorier'])

    const onglet = await screen.findByRole('button', { name: /Configuration site/ })
    expect(onglet.getAttribute('aria-current')).toBe('page')
  })

  it("refuse l'écran d'un rôle que le compte n'a pas", async () => {
    ouvrir('/admin?onglet=config', ['locagest_resp_location'])

    expect(await screen.findByRole('button', { name: /Nouveau séjour/ })).toBeTruthy()
    expect(screen.queryByRole('button', { name: /Configuration site/ })).toBeNull()
  })
})
