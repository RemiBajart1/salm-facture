import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { SejoursFactures } from '../SejoursFactures'

const BASE = '/wp-json/locagest/v1'

let role = 'resp_location'
vi.mock('../../../contexts/AuthContext', () => ({ useAuth: () => ({ user: { role } }) }))

const sejour = (champs: object) => ({
  id: 1, statut: 'NON_CONFIRME', locataire_nom_snapshot: 'Jean Dupont', date_debut: '2027-03-05',
  date_fin: '2027-03-07', nb_nuits: 2, categories: [], bon_numero: 'BR-2027-002', facture_active: null, ...champs,
})

const liste = (items: object[]) => ({ items, total: items.length, page: 0, size: 20 })

describe('SejoursFactures', () => {
  afterEach(() => {
    role = 'resp_location'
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
    expect(screen.getByText('Aucun séjour ne correspond.')).toBeInTheDocument()
  })

  it('ne propose au trésorier ni confirmation ni bon de réservation', async () => {
    role = 'tresorier'
    server.use(http.get(`${BASE}/sejours`, () => HttpResponse.json(liste([sejour({})]))))
    render(<SejoursFactures />)

    await screen.findByText('Jean Dupont')
    expect(screen.queryByRole('button', { name: /Confirmer|Télécharger le BR/ })).not.toBeInTheDocument()
  })
})
