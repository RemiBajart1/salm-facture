import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { Encaissement } from '../Encaissement'

const BASE = '/wp-json/locagest/v1'

describe('Encaissement partiel', () => {
  afterEach(() => vi.restoreAllMocks())

  it('encaisse une partie, affiche le reste et refuse un montant trop grand', async () => {
    let solde = 100
    const montants: unknown[] = []
    server.use(
      http.get(`${BASE}/sejours/1/facture`, () => HttpResponse.json({ id: 1, montant_total: 100, solde })),
      http.post(`${BASE}/sejours/1/facture/regler`, async ({ request }) => {
        montants.push((await request.formData()).get('montant'))
        solde = 60
        return HttpResponse.json({ id: 1, montant_total: 100 })
      }),
    )
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    const onNavigate = vi.fn()
    render(<Encaissement sejourId="1" onNavigate={onNavigate} />)
    await userEvent.click(await screen.findByRole('radio', { name: 'Espèces' }))
    const champ = screen.getByLabelText(/Montant reçu/)
    const confirmer = screen.getByRole('button', { name: /Confirmer l'encaissement/ })

    await userEvent.type(champ, '150')
    await userEvent.click(confirmer)
    expect(champ).toHaveAttribute('aria-invalid', 'true')
    expect(montants).toHaveLength(0)

    await userEvent.clear(champ)
    await userEvent.type(champ, '40')
    await userEvent.click(confirmer)

    expect(await screen.findByText(/40,00 € encaissés/)).toBeInTheDocument()
    expect(screen.getByText('60,00 €')).toBeInTheDocument()
    expect(montants).toEqual(['40.00'])
    expect(onNavigate).not.toHaveBeenCalled()
  })
})
