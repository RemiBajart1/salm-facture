import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { HashRouter, MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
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

  it.each([false, true])("revient à l'onglet précédent (page du site : %s)", async (embarque) => {
    ouvrir(['locagest_tresorier'], embarque)
    await userEvent.click(await screen.findByRole('link', { name: 'Configuration' }))
    await userEvent.click(await screen.findByRole('button', { name: 'Général' }))

    precedent()

    await waitFor(() => expect(screen.getByRole('button', { name: 'Données facturation' }).getAttribute('aria-current')).toBe('page'))
  })

  it('ferme la fenêtre ouverte', async () => {
    window.locagestConfig = { apiBase: '/wp-json/locagest/v1', token: 't', roles: ['locagest_gardien'], signalement: true }
    render(<HashRouter><AuthProvider><App /></AuthProvider></HashRouter>)
    await userEvent.click(await screen.findByRole('button', { name: 'Signaler un problème' }))
    await screen.findByRole('heading', { name: 'Signaler un problème' })

    precedent()

    await waitFor(() => expect(screen.queryByRole('heading', { name: 'Signaler un problème' })).toBeNull())
  })

  const sansTravaux = () => server.use(
    http.get('/wp-json/locagest/v1/travaux', () => HttpResponse.json([])),
    http.get('/wp-json/locagest/v1/sejours', () => HttpResponse.json({ items: [], total: 0, page: 0, size: 100 })),
  )

  it("garde l'écran quand une ancre du thème ajoute une entrée", async () => {
    sansTravaux()
    ouvrir(['locagest_gardien'], true)
    await userEvent.click(await screen.findByRole('button', { name: /Travaux/ }))

    window.dispatchEvent(new PopStateEvent('popstate', { state: null }))

    expect(await titre('Travaux')).toBeTruthy()
  })

  it("répond encore au retour de l'application après un clic sur le rôle actif", async () => {
    sansTravaux()
    window.location.hash = '#/gardien'
    ouvrir(['locagest_gardien', 'locagest_tresorier'])
    await userEvent.click(await screen.findByRole('button', { name: /Travaux/ }))
    // Ce que fait le routeur : l'entrée courante est réécrite sans notre marque.
    window.history.replaceState({ usr: null, key: 'x', idx: 0 }, '')

    await userEvent.click(screen.getByRole('button', { name: /Accueil/ }))

    expect(await titre('Mes séjours')).toBeTruthy()
  })

  it.each([false, true])("ne rouvre pas les nouveautés après leur retour (page du site : %s)", async (embarque) => {
    sansTravaux()
    ouvrir(['locagest_gardien'], embarque)
    await userEvent.click(await screen.findByRole('link', { name: /Nouveautés/ }))
    await userEvent.click(await screen.findByRole('link', { name: /Retour à l'accueil/ }))

    await titre('Mes séjours')
    await waitFor(() => expect(window.history.state?.locagest?.valeurs.route).not.toBe('/nouveautes'))
  })

  it('masque le planning des gardes', async () => {
    sansTravaux()
    ouvrir(['locagest_gardien'])
    await userEvent.click(await screen.findByRole('button', { name: /Réserver une date de garde/ }))
    await screen.findByRole('button', { name: /Masquer les réservations/ })

    precedent()

    expect(await screen.findByRole('button', { name: /Réserver une date de garde/ })).toBeTruthy()
  })

  it('ne quitte pas deux écrans sur un double clic au retour des nouveautés', async () => {
    sansTravaux()
    ouvrir(['locagest_gardien'], true)
    await userEvent.click(await screen.findByRole('link', { name: /Nouveautés/ }))
    const recul = vi.spyOn(window.history, 'back')

    await userEvent.dblClick(await screen.findByRole('link', { name: /Retour à l'accueil/ }))

    await titre('Mes séjours')
    expect(recul).toHaveBeenCalledTimes(1)
    recul.mockRestore()
  })

  it('revient des nouveautés même après une ancre du thème', async () => {
    sansTravaux()
    ouvrir(['locagest_gardien'], true)
    await userEvent.click(await screen.findByRole('link', { name: /Nouveautés/ }))
    // Une ancre : nouvelle entrée sans état, sur la même page.
    window.history.pushState(null, '', '#content')
    window.dispatchEvent(new PopStateEvent('popstate', { state: null }))
    const relu = new Promise((fini) => window.addEventListener('popstate', fini, { once: true }))

    await userEvent.click(screen.getByRole('link', { name: /Retour à l'accueil/ }))
    await relu
    await new Promise((fini) => setTimeout(fini, 750))
    await userEvent.click(screen.getByRole('link', { name: /Retour à l'accueil/ }))

    expect(await titre('Mes séjours')).toBeTruthy()
  })
})
