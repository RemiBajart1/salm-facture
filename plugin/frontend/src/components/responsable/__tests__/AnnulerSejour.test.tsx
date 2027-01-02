import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { AnnulerSejour } from '../AnnulerSejour'
import type { Facture, Sejour } from '../../../types'

const role = { courant: 'resp_location' }
vi.mock('../../../contexts/AuthContext', () => ({ useAuth: () => ({ user: { roles: [role.courant] }, loading: false }) }))

const sejour = { id: '1', statut: 'PLANIFIE', dateArrivee: '2000-01-01' } as Sejour

describe('AnnulerSejour', () => {
  it('envoie le choix de facturation', async () => {
    const onChange = vi.fn()
    let body: unknown
    server.use(http.post('/wp-json/locagest/v1/sejours/1/annuler', async ({ request }) => {
      body = await request.json()
      return HttpResponse.json({})
    }))
    render(<AnnulerSejour sejour={sejour} facture={null} onChange={onChange} />)

    await userEvent.click(screen.getByRole('button', { name: 'Annuler la réservation' }))
    await userEvent.click(screen.getByRole('radio', { name: /Base forfaitaire/ }))
    await userEvent.click(screen.getByRole('checkbox', { name: /énergie/ }))
    await userEvent.click(screen.getByRole('button', { name: "Confirmer l'annulation" }))

    await waitFor(() => expect(onChange).toHaveBeenCalled())
    expect(body).toEqual({ facturation: 'BASE', avec_energie: true, envoyer_email: false })
  })

  it('propose sans frais par défaut à plus de deux mois', async () => {
    render(<AnnulerSejour sejour={{ ...sejour, dateArrivee: '2999-01-01' }} facture={null} onChange={() => {}} />)

    await userEvent.click(screen.getByRole('button', { name: 'Annuler la réservation' }))

    expect(screen.getByRole('radio', { name: 'Sans frais' })).toBeChecked()
  })

  it("n'est pas proposée sur un séjour déjà facturé", () => {
    const { container } = render(
      <AnnulerSejour sejour={sejour} facture={{ statut: 'EMISE' } as Facture} onChange={() => {}} />,
    )
    expect(container).toBeEmptyDOMElement()
  })

  it('annule seul une demande non confirmée', async () => {
    const onChange = vi.fn()
    let body: unknown
    server.use(http.post('/wp-json/locagest/v1/sejours/1/annuler', async ({ request }) => {
      body = await request.json()
      return HttpResponse.json({})
    }))
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    render(<AnnulerSejour sejour={{ ...sejour, statut: 'NON_CONFIRME' }} facture={null} onChange={onChange} />)

    await userEvent.click(screen.getByRole('button', { name: 'Annuler la demande' }))

    await waitFor(() => expect(onChange).toHaveBeenCalled())
    expect(body).toMatchObject({ facturation: 'SANS_FRAIS' })
  })

  it('laisse le resp. location annuler un séjour à facture payée', () => {
    render(<AnnulerSejour sejour={sejour} facture={{ statut: 'PAYEE' } as Facture} onChange={() => {}} />)
    expect(screen.getByRole('button', { name: 'Annuler la réservation' })).toBeInTheDocument()
  })
})
