import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it } from 'vitest'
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
})
