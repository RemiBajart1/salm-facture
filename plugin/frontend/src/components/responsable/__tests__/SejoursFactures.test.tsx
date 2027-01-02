import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { SejoursFactures } from '../SejoursFactures'

const BASE = '/wp-json/locagest/v1'

let roles = ['resp_location']
vi.mock('../../../contexts/AuthContext', () => ({ useAuth: () => ({ user: { roles } }) }))

const sejour = (champs: object) => ({
  id: 1, statut: 'NON_CONFIRME', locataire_nom_snapshot: 'Jean Dupont', date_debut: '2027-03-05',
  date_fin: '2027-03-07', nb_nuits: 2, categories: [], bon_numero: 'BR-2027-002', facture_active: null, ...champs,
})

const liste = (items: object[]) => ({ items, total: items.length, page: 0, size: 20 })

describe('SejoursFactures', () => {
  afterEach(() => {
    roles = ['resp_location']
    vi.restoreAllMocks()
  })

  it('confirme la réservation après validation', async () => {
    let confirme = false
    server.use(
      http.get(`${BASE}/sejours`, () => HttpResponse.json(liste([sejour({ statut: confirme ? 'PLANIFIE' : 'NON_CONFIRME' })]))),
      http.post(`${BASE}/sejours/1/confirmer`, () => {
        confirme = true
        return HttpResponse.json({})
      }),
    )
    const popup = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValue(true)
    render(<SejoursFactures />)
    const bouton = await screen.findByRole('button', { name: /Confirmer la réservation/ })

    await userEvent.click(bouton)
    expect(popup).toHaveBeenCalledTimes(1)
    expect(confirme).toBe(false)

    await userEvent.click(bouton)
    await waitFor(() => expect(screen.queryByRole('button', { name: /Confirmer la réservation/ })).not.toBeInTheDocument())
  })

  it('télécharge le dernier bon et la facture, et affiche leurs numéros', async () => {
    server.use(
      http.get(`${BASE}/sejours`, () => HttpResponse.json(liste([sejour({ statut: 'TERMINE', facture_active: 'FAC-2027-004' })]))),
      http.get(`${BASE}/sejours/1/bons`, () => HttpResponse.json({
        acompte_defaut: 0, acompte: 0,
        bons: [{ numero: 'BR-2027-002', date_generation: '2027-01-02 10:00:00', montant_acompte: 0, valide: true, pdf_url: '/bon.pdf' }],
      })),
      http.get(`${BASE}/sejours/1/facture`, () => HttpResponse.json({ id: 4, sejour_id: 1, numero: 'FAC-2027-004', statut: 'EMISE', pdf_url: '/facture.pdf' })),
    )
    const telecharges: string[] = []
    vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(function (this: HTMLAnchorElement) {
      telecharges.push(`${this.getAttribute('href')} ${this.download}`)
    })
    render(<SejoursFactures />)

    const ligne = within((await screen.findByText('Jean Dupont')).closest('tr')!)
    expect(ligne.getByText('BR-2027-002')).toBeInTheDocument()
    expect(ligne.getByText('FAC-2027-004')).toBeInTheDocument()
    await userEvent.click(ligne.getByRole('button', { name: /Télécharger le BR/ }))
    await userEvent.click(ligne.getByRole('button', { name: /Télécharger la facture/ }))

    await waitFor(() => expect(telecharges).toEqual(['/bon.pdf BR-2027-002.pdf', '/facture.pdf FAC-2027-004.pdf']))
  })

  it('recherche côté serveur par texte et par date', async () => {
    const requetes: string[] = []
    server.use(http.get(`${BASE}/sejours`, ({ request }) => {
      requetes.push(new URL(request.url).search)
      return HttpResponse.json(liste([]))
    }))
    render(<SejoursFactures />)

    await userEvent.type(await screen.findByLabelText('Rechercher'), 'dupont')
    await userEvent.type(screen.getByLabelText('Présent le'), '2027-03-06')

    await waitFor(() => expect(requetes[requetes.length - 1]).toContain('q=dupont&date=2027-03-06'))
    expect(screen.getByText(/Aucun séjour ne correspond/)).toBeInTheDocument()
  })

  it('pagine, trie par date et n’affiche par défaut que les séjours à venir', async () => {
    const requetes: URLSearchParams[] = []
    server.use(http.get(`${BASE}/sejours`, ({ request }) => {
      requetes.push(new URL(request.url).searchParams)
      return HttpResponse.json({ items: [sejour({})], total: 45, page: 0, size: 25 })
    }))
    const derniere = () => Object.fromEntries(requetes[requetes.length - 1])
    render(<SejoursFactures />)

    expect(await screen.findByText('Page 1 sur 2')).toBeInTheDocument()
    expect(derniere()).toMatchObject({ page: '0', actif: '1', sort: 'asc' })
    expect(screen.getByLabelText(/Masquer les séjours passés/)).toBeChecked()

    await userEvent.click(screen.getByRole('button', { name: 'Suivant' }))
    await waitFor(() => expect(derniere()).toMatchObject({ page: '1' }))

    await userEvent.selectOptions(screen.getByLabelText(/Séjours par page/), '100')
    await waitFor(() => expect(derniere()).toMatchObject({ page: '0', size: '100' }))

    // Changer de filtre revient à la première page ; le passé se lit du plus récent au plus ancien
    await userEvent.click(screen.getByLabelText(/Masquer les séjours passés/))
    await waitFor(() => expect(derniere()).toMatchObject({ page: '0', sort: 'desc' }))
    expect(derniere()).not.toHaveProperty('actif')

    await userEvent.click(screen.getByRole('button', { name: /Dates/ }))
    await waitFor(() => expect(derniere()).toMatchObject({ sort: 'asc' }))
  })

  it('garde les filtres utilisables après un chargement en échec', async () => {
    let enPanne = true
    server.use(http.get(`${BASE}/sejours`, () => (
      enPanne ? new HttpResponse(null, { status: 500 }) : HttpResponse.json(liste([sejour({})]))
    )))
    render(<SejoursFactures />)
    expect(await screen.findByText('Impossible de charger les séjours')).toBeInTheDocument()

    enPanne = false
    await userEvent.click(screen.getByLabelText(/Masquer les séjours passés/))

    expect(await screen.findByText('Jean Dupont')).toBeInTheDocument()
    expect(screen.queryByText('Impossible de charger les séjours')).not.toBeInTheDocument()
  })

  it('affiche les totaux de tous les séjours, par année', async () => {
    server.use(http.get(`${BASE}/sejours`, () => HttpResponse.json(liste([]))))
    render(<SejoursFactures />)

    expect(await screen.findByText('Séjours 2027')).toBeInTheDocument()
    expect(screen.getByText('Planifiés 2028')).toBeInTheDocument()
    expect(screen.getByText('CA 2026 facturé')).toBeInTheDocument()
    expect(screen.getByText('CA 2027 prévisionnel')).toBeInTheDocument()
    expect(screen.getByText('CA 2028 prévisionnel')).toBeInTheDocument()
    expect(screen.queryByText('En cours', { selector: 'div' })).not.toBeInTheDocument()
  })

  it('signale des dates déjà prises sans bloquer la modification', async () => {
    server.use(
      http.get(`${BASE}/sejours`, () => HttpResponse.json(liste([sejour({})]))),
      http.get(`${BASE}/sejours/1`, () => HttpResponse.json(sejour({ objet_sejour: 'Fête', locataire_email_snapshot: 'jean@test.fr' }))),
      http.get(`${BASE}/sejours/1/paiements`, () => HttpResponse.json([])),
      http.get(`${BASE}/sejours/1/facture`, () => new HttpResponse(null, { status: 404 })),
      http.get(`${BASE}/sejours/chevauchements`, ({ request }) => {
        expect(new URL(request.url).searchParams.get('exclure')).toBe('1')
        return HttpResponse.json([sejour({ id: 2, locataire_nom_snapshot: 'Chorale', statut: 'PLANIFIE' })])
      }),
    )
    render(<SejoursFactures />)
    await userEvent.click(await screen.findByRole('button', { name: /Voir/ }))
    await userEvent.click(await screen.findByRole('button', { name: /Modifier/ }))

    expect(await screen.findByText(/Dates déjà prises/)).toHaveTextContent('Chorale')
    expect(screen.getByRole('button', { name: /Enregistrer/ })).toBeEnabled()
  })

  it('ne propose au trésorier ni confirmation ni bon de réservation', async () => {
    roles = ['tresorier']
    server.use(http.get(`${BASE}/sejours`, () => HttpResponse.json(liste([sejour({})]))))
    render(<SejoursFactures />)

    await screen.findByText('Jean Dupont')
    expect(screen.queryByRole('button', { name: /Confirmer|Télécharger le BR/ })).not.toBeInTheDocument()
  })

  it('garde la confirmation quand le trésorier est aussi responsable location', async () => {
    roles = ['tresorier', 'resp_location']
    server.use(http.get(`${BASE}/sejours`, () => HttpResponse.json(liste([sejour({ statut: 'NON_CONFIRME' })]))))
    render(<SejoursFactures />)

    expect(await screen.findByRole('button', { name: /Confirmer la réservation/ })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Voir/ }))
    expect(await screen.findByRole('heading', { name: 'Réservation' })).toBeInTheDocument()
  })
})
