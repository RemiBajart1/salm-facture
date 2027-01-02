import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { Travaux } from '../Travaux'
import { travailApi } from '../../../services/api'

vi.mock('../../../utils/photo', () => ({ reduirePhoto: async (f: File) => f, FormatPhotoError: class extends Error {} }))

const BASE = '/wp-json/locagest/v1'

const travail = (id: number, titre: string, statut: string) => ({
  id, titre, statut, piece: 'Chaufferie', categorie: 'Sous-sol', piece_id: 1, precision_lieu: '', description: 'Détail',
  urgent: false, sejour_id: null, auteur: 'Gardien', date: '2025-07-20 10:00:00',
  nb_reponses: 0, derniere_activite: '2025-07-20 10:00:00',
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
    const piece = screen.getByLabelText('Pièce')
    await userEvent.click(piece)
    await screen.findByRole('button', { name: /^Chambre 112/ })

    await userEvent.type(piece, 'etage 112')
    expect(screen.queryByRole('button', { name: /^Chaufferie/ })).not.toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /^Chambre 112/ }))
    expect(piece).toHaveValue('1er étage / Chambre 112')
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

  it('ferme la liste avec Échap sans perdre la pièce choisie', async () => {
    render(<Travaux />)
    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))
    const piece = screen.getByLabelText('Pièce')
    await userEvent.type(piece, 'chauf')
    await userEvent.keyboard('{Enter}')
    expect(piece).toHaveValue('Sous-sol / Chaufferie')

    await userEvent.type(piece, 'zzz')
    expect(screen.getByText('Aucune pièce trouvée')).toBeInTheDocument()
    await userEvent.keyboard('{Escape}')

    expect(piece).toHaveValue('Sous-sol / Chaufferie')
    expect(screen.queryByText('Aucune pièce trouvée')).not.toBeInTheDocument()
  })

  it('envoie les photos choisies dès la création, 20 au plus', async () => {
    const creer = vi.spyOn(travailApi, 'creer').mockResolvedValue({ id: '3', nonEnvoyees: 1 })
    URL.createObjectURL = vi.fn(() => `blob:${Math.random()}`)
    URL.revokeObjectURL = vi.fn()
    server.use(http.get(`${BASE}/travaux/3`, () => HttpResponse.json({ ...travail(3, 'Vitre', 'NOUVEAU'), modifiable: true, photos: [], reponses: [] })))
    render(<Travaux />)
    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))
    await userEvent.type(screen.getByLabelText('Titre'), 'Vitre')
    await userEvent.type(screen.getByLabelText('Pièce'), 'chauf{Enter}')
    await userEvent.type(screen.getByLabelText('Description du problème'), 'Fendue')
    const photos = Array.from({ length: 22 }, (_, i) => new File(['x'], `${i}.jpg`, { type: 'image/jpeg' }))

    await userEvent.upload(screen.getByLabelText(/Choisir dans la galerie/), photos)
    expect(await screen.findByText('Maximum de 20 photos atteint.')).toBeInTheDocument()
    expect(screen.getByRole('alert')).toHaveTextContent('2 photo(s) non ajoutée(s)')
    await userEvent.click(screen.getByRole('button', { name: 'Retirer la photo 1' }))
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    await waitFor(() => expect(creer).toHaveBeenCalledWith(expect.objectContaining({ titre: 'Vitre' }), photos.slice(1, 20), expect.any(Function)))
    expect(await screen.findByText(/1 photo\(s\) non envoyée/)).toBeInTheDocument()
    creer.mockRestore()
  })

  it('trie par dernière activité, indique les réponses et pagine', async () => {
    const liste = Array.from({ length: 12 }, (_, i) => ({
      ...travail(i + 1, `Travail ${i + 1}`, 'NOUVEAU'), derniere_activite: `2025-07-${String(i + 1).padStart(2, '0')} 10:00:00`,
    }))
    liste[0] = { ...liste[0]!, nb_reponses: 2, derniere_activite: '2025-08-01 10:00:00' }
    server.use(http.get(`${BASE}/travaux`, () => HttpResponse.json(liste)))
    render(<Travaux />)
    const titres = async () => (await screen.findAllByText(/^Travail \d+$/)).map((e) => e.textContent)

    expect((await titres()).slice(0, 2)).toEqual(['Travail 1', 'Travail 12'])
    expect(await titres()).toHaveLength(10)
    expect(screen.getByText('2 réponses, dernière le 01/08/2025')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: 'Suivant' }))
    expect(await titres()).toEqual(['Travail 3', 'Travail 2'])

    await userEvent.selectOptions(screen.getByLabelText(/Signalements par page/), '25')
    expect(await titres()).toHaveLength(12)
  })

  it('referme la liste ouverte par la flèche quand on passe à un autre champ', async () => {
    render(<Travaux />)
    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))
    await userEvent.click(screen.getByLabelText('Titre'))
    await userEvent.click(screen.getByRole('button', { name: 'Afficher la liste des pièces' }))
    await screen.findByRole('button', { name: /^Chaufferie/ })

    await userEvent.click(screen.getByLabelText('Titre'))

    expect(screen.queryByRole('button', { name: /^Chaufferie/ })).not.toBeInTheDocument()
  })

  it('retient une pièce écrite en entier, sinon signale qu’aucune n’est choisie', async () => {
    render(<Travaux />)
    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))
    const piece = screen.getByLabelText('Pièce')
    await userEvent.click(piece)
    await screen.findByRole('button', { name: /^Chaufferie/ })

    await userEvent.type(piece, 'chauf')
    await userEvent.click(screen.getByLabelText('Titre'))
    expect(screen.getByRole('alert')).toHaveTextContent('Pièce non choisie')

    await userEvent.type(piece, 'chaufferie')
    await userEvent.click(screen.getByLabelText('Titre'))
    expect(piece).toHaveValue('Sous-sol / Chaufferie')

    await userEvent.type(piece, 'chambr')
    await userEvent.click(screen.getByRole('button', { name: 'Masquer la liste des pièces' }))
    expect(screen.getByRole('alert')).toHaveTextContent('Pièce inchangée')
    expect(piece).toHaveValue('Sous-sol / Chaufferie')
  })

  it('tente toutes les photos et compte les échecs sans recréer le signalement', async () => {
    // Vitest ne sait pas sérialiser un fichier jsdom dans une requête : on remplace fetch.
    let envois = 0
    const fetch = vi.spyOn(globalThis, 'fetch').mockImplementation(async (url) => {
      const echec = String(url).endsWith('/photos') && ++envois === 2
      return new Response(JSON.stringify({ id: 3 }), { status: echec ? 500 : 200, headers: { 'Content-Type': 'application/json' } })
    })
    const images = [1, 2, 3].map(() => new Blob(['x']))
    const saisie = { titre: 'Vitre', pieceId: '1', precisionLieu: '', description: 'Fendue', urgent: false, sejourId: null }
    const suivi = vi.fn()

    await expect(travailApi.creer(saisie, images, suivi)).resolves.toEqual({ id: '3', nonEnvoyees: 1 })
    expect(suivi.mock.calls.flat()).toEqual([0, 1, 2, 3])

    envois = 0
    await expect(travailApi.ajouterPhotos('3', images)).rejects.toThrow('1 photo(s) sur 3')
    expect(envois).toBe(3)
    fetch.mockRestore()
  })

  it('ne permet pas de quitter le formulaire pendant l’envoi', async () => {
    const creer = vi.spyOn(travailApi, 'creer').mockReturnValue(new Promise(() => {}))
    render(<Travaux />)
    await userEvent.click(await screen.findByRole('button', { name: '+ Nouveau signalement' }))
    await userEvent.type(screen.getByLabelText('Titre'), 'Vitre')
    await userEvent.type(screen.getByLabelText('Pièce'), 'chaufferie')
    await userEvent.type(screen.getByLabelText('Description du problème'), 'Fendue')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    expect(screen.getByRole('button', { name: 'Tous les travaux' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Annuler' })).toBeDisabled()
    creer.mockRestore()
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
