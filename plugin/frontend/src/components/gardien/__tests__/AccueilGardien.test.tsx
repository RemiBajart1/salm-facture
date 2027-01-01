import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it } from 'vitest'
import { server } from '../../../test/server'
import { AccueilGardien } from '../AccueilGardien'

const BASE = '/wp-json/locagest/v1'

const sejour = (id: number, date: string, extra: object = {}) => ({
  id, date_debut: date, date_fin: date, statut: 'PLANIFIE', nom_groupe: `Groupe ${id}`, categories: [{ id: 1 }], ...extra,
})

function liste(...items: object[]) {
  return http.get(`${BASE}/sejours`, () => HttpResponse.json({ items, total: items.length, page: 0, size: 100 }))
}

const afficher = () => render(<AccueilGardien onSelectSejour={() => {}} onSelectChecklist={() => {}} />)

describe('AccueilGardien', () => {
  it('garde le dernier séjour passé visible et le marque en cours', async () => {
    let appele = false
    server.use(
      liste(sejour(2, '2000-02-01', { statut: 'TERMINE', marquable: true }), sejour(1, '2000-01-01', { statut: 'TERMINE' })),
      http.post(`${BASE}/sejours/2/en-cours`, () => { appele = true; return HttpResponse.json({}) }),
    )
    afficher()

    await userEvent.click(await screen.findByRole('button', { name: /Marquer en cours/ }))

    await waitFor(() => expect(appele).toBe(true))
    expect(screen.queryByText('Groupe 1')).not.toBeInTheDocument()
  })

  it('propose de terminer le séjour en cours et signale un échec', async () => {
    server.use(
      liste(sejour(3, '2999-01-01', { statut: 'EN_COURS' })),
      http.delete(`${BASE}/sejours/3/en-cours`, () => HttpResponse.json({}, { status: 500 })),
    )
    afficher()

    await userEvent.click(await screen.findByRole('button', { name: /Terminer le séjour/ }))

    expect(await screen.findByText(/n'a pas été enregistré/)).toBeInTheDocument()
  })
})
