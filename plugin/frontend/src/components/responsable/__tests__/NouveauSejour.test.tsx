import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { NouveauSejour } from '../NouveauSejour'
import type { Sejour } from '../../../types'

const BASE = '/wp-json/locagest/v1'

const verres = { id: 5, libelle: 'Location de verres', categorie: 'LOCATION', prix_unitaire: 0.5, unite: 'UNITE', actif: 1, obligatoire: 0 }
const tarif = { id: 1, nom: 'Extérieur', prix_nuit: 18, actif: 1, ordre: 1 }

const sejour = {
  id: '1', statut: 'NON_CONFIRME', nomLocataire: 'Les Ramblers', emailLocataire: 'r@test.fr',
  dateArrivee: '2027-03-06', dateDepart: '2027-03-07', nbNuits: 1, minPersonnesTotal: 40,
  objetSejour: 'Week-end', optionsPresaisies: 'Animaux autorisés', tarifForfaitCategorieId: '1',
  categories: [{ id: '10', tarifPersonneId: '1', nom: 'Extérieur', prixNuit: 16, nbPrevues: 30 }],
} as Sejour

const catalogue = () => [
  http.get(`${BASE}/admin/tarifs`, () => HttpResponse.json([tarif])),
  http.get(`${BASE}/admin/items`, () => HttpResponse.json([verres])),
]

describe('NouveauSejour', () => {
  it('modifie une réservation non confirmée : effectifs, quantités et particularités', async () => {
    let recu: Record<string, unknown> = {}
    const onEnregistre = vi.fn()
    server.use(
      ...catalogue(),
      http.get(`${BASE}/sejours/1/lignes`, () => HttpResponse.json([
        { id: 30, type_ligne: 'SUPPLEMENT', config_item_id: 5, quantite: 12 },
      ])),
      http.put(`${BASE}/sejours/1`, async ({ request }) => {
        recu = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ id: 1, categories: [] })
      }),
    )
    render(<NouveauSejour sejour={sejour} onEnregistre={onEnregistre} />)

    const quantite = await screen.findByRole('textbox', { name: 'Location de verres' })
    expect(quantite).toHaveValue('12')
    await userEvent.click(screen.getByRole('button', { name: 'Augmenter Location de verres' }))
    const effectif = screen.getByLabelText('Effectif Extérieur')
    await userEvent.clear(effectif)
    await userEvent.type(effectif, '45')
    expect(screen.getByLabelText('Particularités')).toHaveValue('Animaux autorisés')

    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer les modifications' }))

    await waitFor(() => expect(onEnregistre).toHaveBeenCalled())
    expect(recu).toMatchObject({
      categories: [{ tarif_personne_id: 1, nb_previsionnel: 45 }],
      supplements: [{ config_item_id: 5, quantite: 13 }],
      options_presaisies: 'Animaux autorisés',
    })
  })

  it('envoie le code postal et la ville du locataire', async () => {
    let recu: Record<string, unknown> = {}
    server.use(
      ...catalogue(),
      http.get(`${BASE}/sejours/1/lignes`, () => HttpResponse.json([])),
      http.put(`${BASE}/sejours/1`, async ({ request }) => {
        recu = (await request.json()) as Record<string, unknown>
        return HttpResponse.json({ id: 1, categories: [] })
      }),
    )
    render(<NouveauSejour sejour={{ ...sejour, codePostalLocataire: '67000' }} />)

    expect(await screen.findByLabelText('Code postal')).toHaveValue('67000')
    await userEvent.type(screen.getByLabelText('Ville'), 'Strasbourg')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer les modifications' }))

    await waitFor(() => expect(recu).toMatchObject({ locataire: { code_postal: '67000', ville: 'Strasbourg' } }))
  })

  it('ne compte pas la réservation modifiée parmi les dates déjà prises', async () => {
    let exclu: string | null = null
    server.use(
      ...catalogue(),
      http.get(`${BASE}/sejours/1/lignes`, () => HttpResponse.json([])),
      http.get(`${BASE}/sejours/chevauchements`, ({ request }) => {
        exclu = new URL(request.url).searchParams.get('exclure')
        return HttpResponse.json([])
      }),
    )
    render(<NouveauSejour sejour={sejour} />)

    await waitFor(() => expect(exclu).toBe('1'))
  })

  it('ne propose pas d’enregistrer si la réservation n’a pas pu être relue', async () => {
    server.use(...catalogue(), http.get(`${BASE}/sejours/1/lignes`, () => new HttpResponse(null, { status: 500 })))
    render(<NouveauSejour sejour={sejour} />)

    expect(await screen.findByText('Impossible de charger les tarifs')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Enregistrer/ })).not.toBeInTheDocument()
  })
})
