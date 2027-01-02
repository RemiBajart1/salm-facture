import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it } from 'vitest'
import { server } from '../../../test/server'
import { SignalementBug } from '../SignalementBug'

const afficher = () => render(<MemoryRouter initialEntries={['/gardien']}><SignalementBug /></MemoryRouter>)

async function remplir() {
  await userEvent.click(screen.getByRole('button', { name: 'Signaler un problème' }))
  await userEvent.type(screen.getByLabelText('Ce que vous faisiez'), 'Saisie')
  await userEvent.type(screen.getByLabelText("Ce qui s'est passé"), 'Erreur')
  await userEvent.type(screen.getByLabelText('Ce qui aurait dû se passer'), 'Enregistrement')
  await userEvent.click(screen.getByRole('checkbox', { name: /aucune donnée personnelle/ }))
  await userEvent.click(screen.getByRole('button', { name: 'Envoyer' }))
}

describe('SignalementBug', () => {
  afterEach(() => { window.locagestConfig = undefined })
  const activer = () => { window.locagestConfig = { apiBase: '/wp-json/locagest/v1', signalement: true } }

  it('reste absent tant que le serveur n’est pas réglé', () => {
    afficher()
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
  })

  it('envoie la saisie avec la page courante et confirme', async () => {
    activer()
    let recu: unknown
    server.use(http.post('/wp-json/locagest/v1/signalements', async ({ request }) => {
      recu = await request.json()
      return HttpResponse.json({ numero: 7 }, { status: 201 })
    }))
    afficher()
    await remplir()
    expect(await screen.findByText(/signalement n° 7 est envoyé/)).toBeInTheDocument()
    expect(recu).toEqual({ etapes: 'Saisie', constate: 'Erreur', attendu: 'Enregistrement', page: '/gardien', confirmation: true })
  })

  it('affiche le motif d’un refus et garde la saisie', async () => {
    activer()
    server.use(http.post('/wp-json/locagest/v1/signalements', () =>
      HttpResponse.json({ message: 'Retirez une adresse e-mail.' }, { status: 400 })))
    afficher()
    await remplir()
    expect(await screen.findByRole('alert')).toHaveTextContent('Retirez une adresse e-mail.')
    expect(screen.getByLabelText('Ce que vous faisiez')).toHaveValue('Saisie')
  })
})
