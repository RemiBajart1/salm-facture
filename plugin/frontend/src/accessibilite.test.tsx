import { AccueilGardien } from './components/gardien/AccueilGardien'
import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import axe from 'axe-core'
import { http, HttpResponse } from 'msw'
import { MemoryRouter } from 'react-router'
import { describe, expect, it, vi } from 'vitest'
import { MenuPrincipal } from './components/common/MenuPrincipal'
import { SignalementBug } from './components/common/SignalementBug'
import { CalendrierDisponibilites } from './components/public/CalendrierDisponibilites'
import { handlers } from './mocks/handlers'
import { server } from './test/server'
import { App } from './App'
import { GardienPage } from './pages/GardienPage'
import { NouveautesPage } from './pages/NouveautesPage'

/** Attributs ARIA sans équivalent HTML natif (voir instructions/spec_techniques/accessibilite.md). */
const ARIA_ADMIS = ['aria-hidden', 'aria-current', 'aria-sort', 'aria-invalid', 'aria-describedby', 'aria-labelledby', 'aria-label', 'role="alert"', 'role="main"']

const sources = import.meta.glob<string>(['./**/*.tsx', '!./**/*.test.tsx'], { query: '?raw', import: 'default', eager: true })

const auth = vi.hoisted(() => ({ user: { roles: ['resp_location'] } }))
vi.mock('./contexts/AuthContext', () => ({ useAuth: () => auth }))

/** Règles axe vérifiables sous jsdom : contrastes et mise en page se contrôlent dans un navigateur. */
async function violations() {
  await waitFor(() => expect(screen.queryByText(/Chargement/)).not.toBeInTheDocument())
  const resultat = await axe.run(document.body, {
    runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice'],
    rules: { 'color-contrast': { enabled: false } },
  })
  return resultat.violations.map((v) => `${v.id} : ${v.nodes.map((n) => n.html).join(' | ')}`)
}

const cliquer = async (nom: RegExp) => userEvent.click((await screen.findAllByRole('button', { name: nom }))[0]!)

/** L'application ouverte sur un écran, avec les droits donnés. */
function ouvrir(chemin: string, ...roles: string[]) {
  auth.user.roles = roles.length ? roles : ['resp_location']
  return render(<MemoryRouter initialEntries={[chemin]}><App /></MemoryRouter>)
}
const aller = async (nom: string) => userEvent.click(await screen.findByRole('link', { name: nom }))

describe('accessibilité des écrans', () => {
  it('n’emploie ARIA que faute d’élément HTML natif', () => {
    const ecarts = Object.entries(sources).flatMap(([fichier, source]) => {
      // Le `>` d'une fonction fléchée ne ferme pas la balise
      const code = source.split('=>').join('')
      return (code.match(/\baria-[a-z]+|\brole="[a-z]+"/g) ?? [])
        .filter((attribut) => !ARIA_ADMIS.includes(attribut))
        // `aria-label` ne nomme que des repères : jamais un champ, un bouton ou un lien
        .concat((code.match(/<(?!nav\b)[a-zA-Z]+\b[^<>]*?\saria-label=/g) ?? []))
        .map((attribut) => `${fichier} : ${attribut}`)
    })
    expect(ecarts).toEqual([])
  })

  const avecDonnees = () => server.use(...handlers)

  it('calendrier public', async () => {
    avecDonnees()
    // La page et son titre principal appartiennent à WordPress
    render(<main><h1>Réservation</h1><CalendrierDisponibilites apiBase="/wp-json/locagest/v1" /></main>)
    await screen.findAllByRole('table')
    expect(await violations()).toEqual([])
  })

  it('dates indisponibles', async () => {
    avecDonnees()
    ouvrir('/indisponibilites')
    await screen.findByRole('table')
    expect(await violations()).toEqual([])
  })

  it('notes de version', async () => {
    render(<NouveautesPage />, { wrapper: MemoryRouter })
    expect(await violations()).toEqual([])
  })

  it('rôles cumulés : menu principal', async () => {
    auth.user.roles = ['tresorier', 'gardien']
    render(<MemoryRouter initialEntries={['/tableau-de-bord']}><MenuPrincipal /></MemoryRouter>)
    expect(screen.getByRole('link', { name: 'Tableau de bord' })).toHaveAttribute('aria-current', 'page')
    expect(await violations()).toEqual([])
    auth.user.roles = ['resp_location']
  })

  it('signalement d’un problème', async () => {
    window.locagestConfig = { apiBase: '/wp-json/locagest/v1', signalement: true }
    // Le titre de niveau 1 est fourni par l'écran qui entoure la barre
    render(<main><h1>Écran</h1><SignalementBug /></main>, { wrapper: MemoryRouter })
    await cliquer(/Signaler un problème/)
    expect(await violations()).toEqual([])
    window.locagestConfig = undefined
  })

  it('responsable location : les rubriques et le détail d’un séjour', async () => {
    avecDonnees()
    ouvrir('/nouveau-sejour')
    await screen.findByRole('table')
    expect(await violations()).toEqual([])

    await aller('Séjours & factures')
    await userEvent.click(await screen.findByRole('checkbox', { name: /Masquer/ }))
    await screen.findAllByRole('button', { name: /Voir/ })
    expect(await violations()).toEqual([])

    await cliquer(/Voir/)
    await screen.findByRole('dialog')
    await screen.findByRole('heading', { name: 'Informations générales' })
    expect(await violations()).toEqual([])

    await cliquer(/Modifier/)
    expect(await violations()).toEqual([])
    // Le bouton « Modifier » a disparu : le focus reste dans la fenêtre
    await waitFor(() => expect(screen.getByRole('dialog')).toContainElement(document.activeElement as HTMLElement))
    expect(document.activeElement).not.toBe(document.body)
  })

  it('trésorier : tableau de bord et chaque sous-onglet de configuration', async () => {
    avecDonnees()
    ouvrir('/tableau-de-bord', 'tresorier')
    await screen.findByText('FAC-2026-002')
    expect(await violations()).toEqual([])

    await aller('Configuration')
    for (const rubrique of ['Données facturation', 'Tarifs / personne', 'Items', 'Bon de réservation', 'Général']) {
      await userEvent.click(screen.getByRole('button', { name: rubrique }))
      await screen.findByRole('table')
      expect(await violations()).toEqual([])
    }
  })

  it('trésorier : le focus revient sur « Modifier », jamais sur « Supprimer »', async () => {
    avecDonnees()
    ouvrir('/configuration?onglet=tarifs', 'tresorier')
    for (const rubrique of ['Tarifs / personne', 'Items']) {
      await userEvent.click(screen.getByRole('button', { name: rubrique }))
      const modifier = (await screen.findAllByRole('button', { name: /^Modifier/ }))[0]!
      const nom = modifier.textContent!.replace(/^✎\s*/, '')
      await userEvent.click(modifier)
      await userEvent.click(screen.getByRole('button', { name: 'Annuler la modification' }))
      expect(screen.getByRole('button', { name: nom })).toHaveFocus()
    }
  })

  it('administrateur : checklists et pièces', async () => {
    avecDonnees()
    ouvrir('/configuration', 'administrateur')
    await screen.findAllByRole('textbox', { name: 'Nom de la checklist' })
    expect(await violations()).toEqual([])
    await userEvent.click(screen.getByRole('button', { name: 'Pièces' }))
    await screen.findByRole('textbox', { name: 'Nouvelle catégorie' })
    expect(await violations()).toEqual([])
    auth.user.roles = ['resp_location']
  })

  it('responsable location : planning des gardes', async () => {
    avecDonnees()
    ouvrir('/planning')
    await screen.findAllByRole('button', { name: /^Ajouter/ })
    await screen.findByText(/Paul M. disponible/)
    expect(await violations()).toEqual([])
  })

  it('gardien : réservation d’une date de garde et horaires partiels', async () => {
    // Le titre de niveau 1 est fourni par la page qui entoure l'écran
    render(<main><h1>Écran</h1><AccueilGardien onSelectSejour={() => {}} onSelectChecklist={() => {}} onSelectCompteRendu={() => {}}
      onOuvrirTravaux={() => {}} onSelectReservation={() => {}} /></main>)
    await cliquer(/Réserver une date de garde, voir le planning/)
    await cliquer(/^➕? ?Réserver une date de garde$/)
    await screen.findByLabelText("Heure d'arrivée")
    expect(await violations()).toEqual([])

    await userEvent.click(screen.getByRole('radio', { name: 'Calendrier' }))
    await screen.findAllByRole('table')
    expect(await violations()).toEqual([])
    await userEvent.click(within(screen.getAllByRole('table')[1]!).getAllByRole('button')[0]!)
    await screen.findByRole('heading', { level: 2, name: /^Le / })
    expect(await violations()).toEqual([])
  })

  it('gardien : accueil, checklist, saisie, suppléments et récapitulatif', async () => {
    avecDonnees()
    render(<GardienPage />, { wrapper: MemoryRouter })
    await userEvent.click(await screen.findByRole('radio', { name: 'Tous' }))
    await screen.findAllByRole('button', { name: /Checklist/ })
    expect(await violations()).toEqual([])

    await cliquer(/Checklist/)
    await screen.findByRole('heading', { level: 1, name: 'Checklist' })
    expect(await violations()).toEqual([])
    if (screen.queryByRole('button', { name: /je modifie ce séjour/ })) await cliquer(/je modifie ce séjour/)
    await cliquer(/Signaler une intervention nécessaire/)
    await userEvent.click(await screen.findByRole('textbox', { name: 'Pièce' }))
    await screen.findByRole('button', { name: /^Chaufferie/ })
    expect(await violations()).toEqual([])
    await cliquer(/Accueil/)

    await userEvent.click((await screen.findAllByText(/→/))[0]!.closest('button')!)
    await screen.findByRole('heading', { level: 1, name: 'Coordonnées' })
    expect(screen.getByRole('heading', { level: 1 })).toHaveFocus()
    expect(await violations()).toEqual([])

    for (const [suivant, titre] of [[/Suivant/, 'Participants'], [/Suivant/, 'Suppléments'], [/Suivant/, 'Récapitulatif']] as const) {
      await cliquer(suivant)
      await screen.findByRole('heading', { level: 1, name: titre })
      expect(await violations()).toEqual([])
    }
  })

  it('gardien et responsable location : compte-rendu', async () => {
    avecDonnees()
    const gardien = render(<GardienPage />, { wrapper: MemoryRouter })
    await userEvent.click(await screen.findByRole('radio', { name: 'Tous' }))
    await cliquer(/Compte-rendu/)
    await screen.findByRole('heading', { level: 1, name: 'Compte-rendu' })
    await screen.findByRole('heading', { name: 'Photos' })
    expect(await violations()).toEqual([])
    gardien.unmount()

    ouvrir('/sejours')
    await cliquer(/Compte-rendu/)
    await screen.findByRole('heading', { name: 'Photos' })
    expect(await violations()).toEqual([])
  })

  it('gardien : travaux, signalement et fiche', async () => {
    localStorage.clear()
    avecDonnees()
    render(<GardienPage />, { wrapper: MemoryRouter })
    await cliquer(/Travaux de la maison/)
    await screen.findByRole('button', { name: /Nouveau signalement/ })
    expect(await violations()).toEqual([])

    await cliquer(/Nouveau signalement/)
    await userEvent.click(await screen.findByRole('textbox', { name: 'Pièce' }))
    await screen.findByRole('button', { name: /^Chaufferie/ })
    // Le bouton activé a disparu : le focus reste dans l'écran
    await waitFor(() => expect(document.activeElement).not.toBe(document.body))
    expect(await violations()).toEqual([])

    await cliquer(/Tous les travaux/)
    await userEvent.click((await screen.findByText(/Panne lave-vaisselle/)).closest('button')!)
    await screen.findByRole('heading', { name: 'Répondre' })
    await waitFor(() => expect(document.activeElement).not.toBe(document.body))
    expect(await violations()).toEqual([])

    await cliquer(/^Modifier/)
    await userEvent.click(await screen.findByRole('textbox', { name: 'Pièce' }))
    await screen.findByRole('button', { name: /^Chaufferie/ })
    await waitFor(() => expect(document.activeElement).not.toBe(document.body))
    expect(await violations()).toEqual([])
    await cliquer(/Annuler/)

    await userEvent.selectOptions(await screen.findByRole('combobox', { name: 'Statut' }), 'EN_COURS')
    await cliquer(/Ajouter la réponse/)
    await cliquer(/Modifier la réponse/)
    expect(await violations()).toEqual([])
  })

  it('gardien : travail ajouté depuis un compte-rendu', async () => {
    localStorage.clear()
    avecDonnees()
    server.use(http.get('/wp-json/locagest/v1/sejours/:id/compte-rendu', () => HttpResponse.json({
      modifiable: true, commentaire: 'Vitre fendue', auteur: null, nb_nuitees: null, version: 1, photos: [], checklists: [],
    })))
    render(<GardienPage />, { wrapper: MemoryRouter })
    await userEvent.click(await screen.findByRole('radio', { name: 'Tous' }))
    await cliquer(/Compte-rendu/)
    await userEvent.click(await screen.findByRole('checkbox', { name: 'Ajouter un travail à prévoir' }))
    await userEvent.click(await screen.findByRole('textbox', { name: 'Pièce' }))
    await screen.findByRole('button', { name: /^Chaufferie/ })
    expect(await violations()).toEqual([])
  })
})
