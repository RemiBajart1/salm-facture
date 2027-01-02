import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { Checklist } from './Checklist'
import { AccueilGardien } from './AccueilGardien'
import { server } from '../../test/server'

const BASE = '/wp-json/locagest/v1'
const dans = (jours: number) => new Date(Date.now() + jours * 86400000).toISOString().slice(0, 10)

describe('gardes, côté gardien', () => {
  let demandes: number

  beforeEach(() => { demandes = 0 })

  const prise = () => http.post(`${BASE}/sejours/:id/gardes/moi`, () => { demandes++; return HttpResponse.json({ ok: true }) })

  it('un gardien non affecté prend le séjour puis peut saisir la checklist', async () => {
    server.use(
      prise(),
      http.get(`${BASE}/sejours/:id/checklists`, () => HttpResponse.json({
        modifiable: demandes > 0, peut_prendre: demandes === 0, checklists: [],
      })),
    )
    render(<Checklist sejourId="1" />)

    await userEvent.click(await screen.findByRole('button', { name: /Prendre ce séjour/ }))

    await waitFor(() => expect(screen.queryByText(/Lecture seule/)).not.toBeInTheDocument())
    expect(screen.getByText(/Vous êtes de garde/)).toHaveFocus()
  })

  it('annonce la garde acquise même si l’écran ne peut pas être rechargé', async () => {
    server.use(
      prise(),
      http.get(`${BASE}/sejours/:id/checklists`, () => demandes > 0
        ? new HttpResponse(null, { status: 500 })
        : HttpResponse.json({ modifiable: false, peut_prendre: true, checklists: [] })),
    )
    render(<Checklist sejourId="1" />)

    await userEvent.click(await screen.findByRole('button', { name: /Prendre ce séjour/ }))

    expect(await screen.findByText(/Vous êtes de garde. L'écran n'a pas pu être actualisé/)).toHaveFocus()
    expect(screen.queryByText(/La saisie ouvrira/)).not.toBeInTheDocument()
  })

  it('la liste montre les gardiens et propose de prendre le séjour', async () => {
    server.use(
      prise(),
      http.get(`${BASE}/sejours`, () => HttpResponse.json({
        items: [{
          id: 5, statut: 'PLANIFIE', date_debut: dans(3), date_fin: dans(5), nb_nuits: 2, categories: [],
          locataire_nom_snapshot: 'Famille Test', gardiens: [{ id: 10, nom: 'Marie D.' }], de_garde: false, prenable: true,
        }],
        total: 1, page: 0, size: 100,
      })),
    )
    render(<AccueilGardien onSelectSejour={() => {}} onSelectChecklist={() => {}} onSelectCompteRendu={() => {}}
      onOuvrirTravaux={() => {}} onSelectReservation={() => {}} />)

    expect(await screen.findByText('Garde : Marie D.')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Prendre ce séjour/ }))

    expect(await screen.findByText(/Vous êtes de garde/)).toHaveFocus()
    expect(demandes).toBe(1)
  })

  it('la carte du dernier séjour passé se met à jour après la prise, puis le désistement', async () => {
    let deGarde = false
    server.use(
      http.post(`${BASE}/sejours/:id/gardes/moi`, () => { deGarde = true; return HttpResponse.json({ ok: true }) }),
      http.delete(`${BASE}/sejours/:id/gardes/moi`, () => { deGarde = false; return HttpResponse.json({ ok: true }) }),
      http.get(`${BASE}/sejours`, ({ request }) => {
        // Le séjour passé n'est que dans la liste complète ; celui à venir dans les deux.
        const actifs = new URL(request.url).searchParams.get('actif') === '1'
        const commun = { statut: 'PLANIFIE', nb_nuits: 1, categories: [] }
        const passe = { ...commun, id: 4, date_debut: dans(-3), date_fin: dans(-2), gardiens: deGarde ? [{ id: 10, nom: 'Marie D.' }] : [], de_garde: deGarde, prenable: !deGarde }
        const futur = { ...commun, id: 5, date_debut: dans(9), date_fin: dans(10), gardiens: [], de_garde: true, prenable: false }
        const items = actifs ? [futur] : [futur, passe]
        return HttpResponse.json({ items, total: items.length, page: 0, size: 100 })
      }),
    )
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    render(<AccueilGardien onSelectSejour={() => {}} onSelectChecklist={() => {}} onSelectCompteRendu={() => {}}
      onOuvrirTravaux={() => {}} onSelectReservation={() => {}} />)

    await userEvent.click(await screen.findByRole('button', { name: /Prendre ce séjour/ }))
    expect(await screen.findByText('Garde : Marie D.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Prendre ce séjour/ })).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: /Me désister/ }))
    expect(await screen.findByText(/Vous n'êtes plus de garde/)).toHaveFocus()
  })
})
