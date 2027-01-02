import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { HashRouter, MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it } from 'vitest'
import { App } from './App'
import { AuthProvider } from './contexts/AuthContext'
import { server } from './test/server'

const ouvrir = (roles: string[], embarque = false) => {
  window.locagestConfig = { apiBase: '/wp-json/locagest/v1', token: 't', roles, ...(embarque && { embarque: '1' }) }
  const Routeur = embarque ? MemoryRouter : HashRouter
  render(<Routeur><AuthProvider><App /></AuthProvider></Routeur>)
}
const precedent = () => window.history.back()
const titre = (name: string) => screen.findByRole('heading', { level: 1, name })

describe('bouton « précédent » du navigateur', () => {
  afterEach(() => {
    delete window.locagestConfig
    window.location.hash = ''
  })

  it.each([false, true])("revient à l'accueil gardien (page du site : %s)", async (embarque) => {
    server.use(
      http.get('/wp-json/locagest/v1/travaux', () => HttpResponse.json([])),
      http.get('/wp-json/locagest/v1/sejours', () => HttpResponse.json({ items: [], total: 0, page: 0, size: 100 })),
    )
    ouvrir(['locagest_gardien'], embarque)
    await userEvent.click(await screen.findByRole('button', { name: /Travaux/ }))
    await titre('Travaux')
    await userEvent.click(await screen.findByRole('button', { name: /Nouveau signalement/ }))
    await screen.findByRole('button', { name: /Tous les travaux/ })

    precedent()
    expect(await screen.findByRole('button', { name: /Nouveau signalement/ })).toBeTruthy()
    precedent()
    expect(await titre('Mes séjours')).toBeTruthy()
  })

  it("ne garde pas l'écran quitté par le retour de l'application", async () => {
    server.use(
      http.get('/wp-json/locagest/v1/travaux', () => HttpResponse.json([])),
      http.get('/wp-json/locagest/v1/sejours', () => HttpResponse.json({ items: [], total: 0, page: 0, size: 100 })),
    )
    ouvrir(['locagest_gardien'])
    await userEvent.click(await screen.findByRole('button', { name: /Travaux/ }))
    const rang = window.history.state.locagest.rang

    await userEvent.click(await screen.findByRole('button', { name: /Accueil/ }))

    await titre('Mes séjours')
    await waitFor(() => expect(window.history.state?.locagest?.rang ?? 0).toBe(rang - 1))
  })

  it('revient des nouveautés dans une page du site', async () => {
    ouvrir(['locagest_gardien'], true)
    await userEvent.click(await screen.findByRole('link', { name: /Nouveautés/ }))
    await screen.findByRole('link', { name: /Retour à l'accueil/ })

    precedent()

    expect(await titre('Mes séjours')).toBeTruthy()
  })

  it("revient à l'onglet précédent", async () => {
    ouvrir(['locagest_tresorier'])
    await userEvent.click(await screen.findByRole('button', { name: /Configuration site/ }))

    precedent()

    await waitFor(() => expect(screen.getByRole('button', { name: /Tarifs/ }).getAttribute('aria-current')).toBe('page'))
  })

  it('ferme la fenêtre ouverte', async () => {
    window.locagestConfig = { apiBase: '/wp-json/locagest/v1', token: 't', roles: ['locagest_gardien'], signalement: true }
    render(<HashRouter><AuthProvider><App /></AuthProvider></HashRouter>)
    await userEvent.click(await screen.findByRole('button', { name: 'Signaler un problème' }))
    await screen.findByRole('heading', { name: 'Signaler un problème' })

    precedent()

    await waitFor(() => expect(screen.queryByRole('heading', { name: 'Signaler un problème' })).toBeNull())
  })
})
