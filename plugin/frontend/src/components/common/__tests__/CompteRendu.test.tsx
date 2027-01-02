import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { compteRenduApi } from '../../../services/api'
import { CompteRendu } from '../CompteRendu'

const BASE = '/wp-json/locagest/v1'

vi.mock('../../../utils/photo', () => ({ reduirePhotos: async (f: File[]) => ({ images: f }), FormatPhotoError: class extends Error {} }))

function reponse(modifiable: boolean) {
  return http.get(`${BASE}/sejours/1/compte-rendu`, () => HttpResponse.json({
    modifiable,
    commentaire: 'Robinet qui fuit',
    auteur: 'Gardien Test',
    nb_nuitees: 27,
    photos: [{ id: 3, url: '/photo.jpg' }],
    checklists: [{ id: 1, nom: 'Ouverture', items: [{ id: 5, libelle: 'Ouvrir le portail', type: 'CASE', valeur: '1' }] }],
  }))
}

describe('CompteRendu', () => {
  beforeEach(() => localStorage.clear())

  it("garde le texte sur l'appareil quand l'enregistrement échoue", async () => {
    server.use(reponse(true), http.put(`${BASE}/sejours/1/compte-rendu`, () => new HttpResponse(null, { status: 500 })))
    const { unmount } = render(<CompteRendu sejourId="1" />)
    await userEvent.type(await screen.findByLabelText('Commentaire sur le séjour'), ' au 2e')
    await userEvent.tab()
    expect(await screen.findByRole('alert')).toHaveTextContent('Non enregistré')
    unmount()

    render(<CompteRendu sejourId="1" />)

    expect(await screen.findByLabelText('Commentaire sur le séjour')).toHaveValue('Robinet qui fuit au 2e')
  })

  it('enregistre le commentaire modifié et avertit sur les données personnelles', async () => {
    let recu: unknown
    server.use(reponse(true), http.put(`${BASE}/sejours/1/compte-rendu`, async ({ request }) => {
      recu = await request.json()
      return HttpResponse.json({ version: 1 })
    }))
    render(<CompteRendu sejourId="1" />)
    const champ = await screen.findByLabelText('Commentaire sur le séjour')
    expect(screen.getByText(/aucune donnée personnelle/)).toBeInTheDocument()

    await userEvent.type(champ, ' au 2e')
    await userEvent.tab()

    await waitFor(() => expect(recu).toEqual({ commentaire: 'Robinet qui fuit au 2e', version: null }))
    expect(await screen.findByRole('button', { name: 'Enregistré' })).toBeInTheDocument()
  })

  it("n'écrase pas l'autre gardien sans un nouveau clic après un conflit", async () => {
    const versions: (number | null)[] = []
    server.use(reponse(true), http.put(`${BASE}/sejours/1/compte-rendu`, async ({ request }) => {
      versions.push((await request.json() as { version: number | null }).version)
      return versions.length === 1 ? new HttpResponse(null, { status: 409 }) : HttpResponse.json({ version: 3 })
    }))
    render(<CompteRendu sejourId="1" />)
    await userEvent.type(await screen.findByLabelText('Commentaire sur le séjour'), ' au 2e')

    // « blur » et clic partent ensemble
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Un autre gardien')
    await userEvent.click(screen.getByLabelText('Commentaire sur le séjour'))
    await userEvent.tab({ shift: true })
    expect(versions).toHaveLength(1)

    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))
    await waitFor(() => expect(versions).toHaveLength(2))
  })

  it('signale que le brouillon retrouvé date d\'avant la saisie d\'un autre', async () => {
    localStorage.setItem('locagest-cr-1', JSON.stringify({ texte: 'Mon brouillon', version: 4 }))
    server.use(reponse(true))
    render(<CompteRendu sejourId="1" />)

    expect(await screen.findByRole('alert')).toHaveTextContent('Robinet qui fuit')
    expect(screen.getByLabelText('Commentaire sur le séjour')).toHaveValue('Mon brouillon')
  })

  it('envoie les photos une par une', async () => {
    let requetes = 0
    // Vitest ne sait pas sérialiser un fichier jsdom dans une requête : on remplace fetch.
    const fetch = vi.spyOn(globalThis, 'fetch').mockImplementation(async () => {
      requetes++
      return new Response('{"ok":true}', { headers: { 'Content-Type': 'application/json' } })
    })

    await compteRenduApi.ajouterPhotos('1', [new Blob(['x']), new Blob(['y']), new Blob(['z'])])

    expect(requetes).toBe(3)
    fetch.mockRestore()
  })

  it('envoie la photo choisie', async () => {
    // Vitest ne sait pas sérialiser un fichier jsdom dans une requête : on observe l'appel à l'API.
    const envoi = vi.spyOn(compteRenduApi, 'ajouterPhotos').mockResolvedValue()
    server.use(reponse(true))
    render(<CompteRendu sejourId="1" />)
    const photo = new File(['x'], 'a.jpg', { type: 'image/jpeg' })

    await userEvent.upload(await screen.findByLabelText(/Choisir dans la galerie/), photo)

    await waitFor(() => expect(envoi).toHaveBeenCalledWith('1', [photo]))
  })

  it('est en lecture seule pour le responsable, avec nuitées et checklist', async () => {
    server.use(reponse(true))
    render(<CompteRendu sejourId="1" lectureSeule />)

    expect(await screen.findByText('Robinet qui fuit')).toBeInTheDocument()
    expect(screen.getByText('27')).toBeInTheDocument()
    expect(screen.getByText('Fait :')).toBeInTheDocument()
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Supprimer la photo/ })).not.toBeInTheDocument()
  })
})
