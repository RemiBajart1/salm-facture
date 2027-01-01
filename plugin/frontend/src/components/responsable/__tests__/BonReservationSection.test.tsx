import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { BonReservationSection } from '../BonReservationSection'
import type { Sejour } from '../../../types'

const BASE = '/wp-json/locagest/v1'
const sejour = { id: '1', statut: 'NON_CONFIRME' } as Sejour
const reservation = { acompte_defaut: 720, acompte: 720, bons: [] }

describe('BonReservationSection', () => {
  it("génère un bon avec l'acompte modifié", async () => {
    let recu: unknown
    server.use(
      http.get(`${BASE}/sejours/1/bons`, () => HttpResponse.json(reservation)),
      http.post(`${BASE}/sejours/1/bons`, async ({ request }) => {
        recu = await request.json()
        return HttpResponse.json({
          ...reservation,
          acompte: 500,
          bons: [{ numero: 'BR-2026-001', date_generation: '2026-01-02 10:00:00', montant_acompte: 500, valide: true, pdf_url: '#' }],
        })
      }),
    )
    render(<BonReservationSection sejour={sejour} onConfirme={vi.fn()} />)

    const champ = await screen.findByLabelText(/Acompte à verser/)
    await userEvent.clear(champ)
    await userEvent.type(champ, '500')
    await userEvent.click(screen.getByRole('button', { name: 'Générer un bon' }))

    expect(await screen.findByText(/BR-2026-001 ·/)).toBeInTheDocument()
    expect(recu).toEqual({ montant_acompte: 500 })
  })

  it('confirme la réservation', async () => {
    const onConfirme = vi.fn()
    server.use(
      http.get(`${BASE}/sejours/1/bons`, () => HttpResponse.json(reservation)),
      http.post(`${BASE}/sejours/1/confirmer`, () => HttpResponse.json({})),
    )
    render(<BonReservationSection sejour={sejour} onConfirme={onConfirme} />)

    await userEvent.click(screen.getByRole('button', { name: 'Confirmer la réservation' }))

    await waitFor(() => expect(onConfirme).toHaveBeenCalled())
  })
})
