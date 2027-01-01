import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { Encaissement } from '../Encaissement'
import { Recapitulatif } from '../Recapitulatif'

const BASE = '/wp-json/locagest/v1/sejours/1'
const facture = (statut: string) => ({ id: 1, sejour_id: 1, numero: 'PF-2027-1-1', statut, montant_total: 720 })

function repondre(statut: string) {
  server.use(
    http.get(BASE, () => HttpResponse.json({ id: 1, statut: 'PLANIFIE', date_debut: '2027-03-05', date_fin: '2027-03-07', categories: [] })),
    http.get(`${BASE}/lignes`, () => HttpResponse.json([])),
    http.get(`${BASE}/paiements`, () => HttpResponse.json([])),
    http.get(`${BASE}/facture`, () => HttpResponse.json(facture(statut))),
  )
}

describe('Facture proforma', () => {
  afterEach(() => vi.restoreAllMocks())

  it("peut être annulée ou encaissée tant qu'elle n'est pas réglée", async () => {
    repondre('PROFORMA')
    const onNavigate = vi.fn()
    render(<Recapitulatif sejourId="1" onNavigate={onNavigate} />)

    await userEvent.click(await screen.findByRole('button', { name: /Encaisser/ }))

    expect(onNavigate).toHaveBeenCalledWith('encaissement')
    expect(screen.getByRole('button', { name: /Annuler la proforma/ })).toBeInTheDocument()
  })

  it('devenue facture réglée, ne propose plus aucune action', async () => {
    repondre('PAYEE')
    render(<Recapitulatif sejourId="1" onNavigate={() => {}} />)

    expect(await screen.findByText(/aucune modification possible/)).toBeInTheDocument()
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
  })

  it('montre la photo du chèque consultable', async () => {
    repondre('PAYEE')
    server.use(
      http.get(`${BASE}/paiements`, () => HttpResponse.json([{ id: 3, montant: '720', mode: 'CHEQUE', nb_photos: 1 }])),
      http.get(`${BASE}/paiements/3/photo`, () => HttpResponse.json({ photos: ['/cheque.jpg'] })),
    )
    render(<Recapitulatif sejourId="1" onNavigate={() => {}} />)

    await userEvent.click(await screen.findByRole('button', { name: /Voir la photo/ }))

    expect(await screen.findByRole('img', { name: 'Photo du chèque 1' })).toHaveAttribute('src', '/cheque.jpg')
  })

  it('exige la photo du chèque avant de confirmer', async () => {
    repondre('PROFORMA')
    render(<Encaissement sejourId="1" onNavigate={() => {}} />)

    expect(await screen.findByRole('button', { name: 'Ajoutez la photo du chèque' })).toBeDisabled()

    await userEvent.upload(document.querySelector<HTMLInputElement>('input[type=file]')!, new File(['x'], 'cheque.jpg', { type: 'image/jpeg' }))

    expect(screen.getByRole('button', { name: /Confirmer l'encaissement/ })).toBeEnabled()
  })

  it('en espèces, devient une facture réglée après confirmation', async () => {
    repondre('PROFORMA')
    let mode: unknown
    server.use(http.post(`${BASE}/facture/regler`, async ({ request }) => {
      mode = (await request.formData()).get('mode')
      return HttpResponse.json(facture('PAYEE'))
    }))
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    const onNavigate = vi.fn()
    render(<Encaissement sejourId="1" onNavigate={onNavigate} />)

    await userEvent.click(await screen.findByRole('radio', { name: /Espèces/ }))
    await userEvent.click(screen.getByRole('button', { name: /Confirmer l'encaissement/ }))

    await vi.waitFor(() => expect(onNavigate).toHaveBeenCalledWith('succes'))
    expect(mode).toBe('ESPECES')
  })
})
