import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it } from 'vitest'
import { server } from '../../../test/server'
import { BonGardien } from '../BonGardien'

describe('BonGardien', () => {
  it('propose le bon valide en téléchargement', async () => {
    server.use(http.get('/wp-json/locagest/v1/sejours/1/bons', () => HttpResponse.json({
      acompte_defaut: 720,
      acompte: 720,
      bons: [{ numero: 'BR-2026-001', date_generation: '2026-01-02 10:00:00', montant_acompte: 720, valide: true, pdf_url: '/bon.pdf' }],
    })))
    render(<BonGardien sejourId="1" />)

    await userEvent.click(screen.getByRole('button', { name: /Bon de réservation/ }))

    expect(await screen.findByRole('link', { name: /BR-2026-001/ })).toHaveAttribute('href', '/bon.pdf')
  })

  it("signale l'absence de bon", async () => {
    server.use(http.get('/wp-json/locagest/v1/sejours/1/bons', () =>
      HttpResponse.json({ acompte_defaut: 720, acompte: 720, bons: [] })))
    render(<BonGardien sejourId="1" />)

    await userEvent.click(screen.getByRole('button', { name: /Bon de réservation/ }))

    expect(await screen.findByRole('status')).toHaveTextContent('Aucun bon')
  })
})
