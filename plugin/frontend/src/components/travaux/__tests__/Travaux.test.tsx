import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it } from 'vitest'
import { server } from '../../../test/server'
import { Travaux } from '../Travaux'

const BASE = '/wp-json/locagest/v1'

const travail = (id: number, titre: string, statut: string) => ({
  id, titre, statut, piece: 'Chaufferie', categorie: 'Sous-sol', piece_id: 1, precision_lieu: '', description: 'Détail',
  urgent: false, sejour_id: null, auteur: 'Gardien', date: '2025-07-20 10:00:00',
})

describe('Travaux', () => {
  beforeEach(() => localStorage.clear())
  beforeEach(() => server.use(
    http.get(`${BASE}/travaux`, () => HttpResponse.json([travail(1, 'Fuite', 'NOUVEAU'), travail(2, 'Vitre', 'RESOLU')])),
    http.get(`${BASE}/pieces`, () => HttpResponse.json([
      { id: 1, nom: 'Sous-sol', pieces: [{ id: 1, nom: 'Chaufferie' }] },
      { id: 2, nom: '1er étage', pieces: [{ id: 2, nom: 'Chambre 112' }] },
    ])),
    http.get(`${BASE}/sejours`, () => HttpResponse.json({ items: [], total: 0, page: 0, size: 100 })),
  ))

  it('masque par défaut les travaux résolus', async () => {
    render(<Travaux />)

    expect(await screen.findByText('Fuite')).toBeInTheDocument()
    expect(screen.queryByText('Vitre')).not.toBeInTheDocument()
    await userEvent.selectOptions(screen.getByLabelText('Filtrer par statut'), 'RESOLU')
    expect(screen.getByText('Vitre')).toBeInTheDocument()
  })

  it('filtre les pièces à la saisie puis crée le signalement', async () => {
    let recu: unknown
    server.use(
      http.post(`${BASE}/travaux`, async ({ request }) => {
        recu = await request.json()
        return HttpResponse.json({ id: 3 })
      }),
      http.get(`${BASE}/travaux/3`, () => HttpResponse.json({ ...travail(3, 'Lit cassé', 'NOUVEAU'), modifiable: true, photos: [], reponses: [] })),
    )
    render(<Travaux />)
    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))
    await screen.findByRole('option', { name: 'Chambre 112' })

    await userEvent.type(screen.getByLabelText('Filtrer les pièces'), 'etage')
    expect(screen.queryByRole('option', { name: 'Chaufferie' })).not.toBeInTheDocument()
    await userEvent.selectOptions(screen.getByLabelText('Pièce'), '2')
    await userEvent.type(screen.getByLabelText('Titre'), 'Lit cassé')
    await userEvent.type(screen.getByLabelText('Description du problème'), 'Pied cassé')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    await waitFor(() => expect(recu).toEqual({
      titre: 'Lit cassé', piece_id: 2, precision_lieu: '', description: 'Pied cassé', urgent: false, sejour_id: null,
    }))
    expect(await screen.findByRole('button', { name: 'Modifier' })).toBeInTheDocument()
  })

  it('garde la saisie après un retour à la liste', async () => {
    render(<Travaux />)
    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))
    await userEvent.type(screen.getByLabelText('Titre'), 'Vitre')

    await userEvent.click(screen.getByRole('button', { name: 'Tous les travaux' }))
    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))

    expect(screen.getByLabelText('Titre')).toHaveValue('Vitre')
  })

  it("ouvre le formulaire malgré un brouillon illisible", async () => {
    localStorage.setItem('locagest-travail-nouveau', '{"titre":')
    render(<Travaux />)

    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))

    expect(screen.getByLabelText('Titre')).toHaveValue('')
    expect(localStorage.getItem('locagest-travail-nouveau')).toBeNull()
  })

  it('ajoute une réponse avec son statut', async () => {
    let recu: unknown
    server.use(
      http.get(`${BASE}/travaux/1`, () => HttpResponse.json({ ...travail(1, 'Fuite', 'NOUVEAU'), modifiable: false, photos: [], reponses: [] })),
      http.post(`${BASE}/travaux/1/reponses`, async ({ request }) => {
        recu = await request.json()
        return HttpResponse.json({ ok: true })
      }),
    )
    render(<Travaux />)
    await userEvent.click(await screen.findByText('Fuite'))

    await userEvent.selectOptions(await screen.findByLabelText('Statut'), 'RESOLU')
    await userEvent.click(screen.getByRole('button', { name: 'Ajouter la réponse' }))

    await waitFor(() => expect(recu).toEqual({ statut: 'RESOLU', commentaire: '' }))
    expect(screen.queryByRole('button', { name: 'Modifier' })).not.toBeInTheDocument()
  })
})
