import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { ModifierSejour } from '../ModifierSejour'
import type { Facture, Sejour } from '../../../types'

const role = { courant: 'resp_location' }
vi.mock('../../../contexts/AuthContext', () => ({ useAuth: () => ({ user: { roles: [role.courant] }, loading: false }) }))

const sejour = { id: '1', statut: 'PLANIFIE', dateDepart: '2999-01-01' } as Sejour
const facture = { numero: 'FAC-2026-001', statut: 'PAYEE' } as Facture

describe('ModifierSejour', () => {
  it('modifie directement un séjour à venir non facturé', async () => {
    const onModifier = vi.fn()
    render(<ModifierSejour sejour={sejour} facture={null} onModifier={onModifier} />)

    await userEvent.click(screen.getByRole('button', { name: /Modifier/ }))

    expect(onModifier).toHaveBeenCalledWith(false)
  })

  it('ouvre la correction d’une facture payée pour le trésorier', async () => {
    role.courant = 'tresorier'
    const onModifier = vi.fn()
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    server.use(http.post('/wp-json/locagest/v1/sejours/1/facture/correction', () => HttpResponse.json({})))
    render(<ModifierSejour sejour={sejour} facture={facture} onModifier={onModifier} />)

    await userEvent.click(screen.getByRole('button', { name: /réouvrir le séjour/ }))

    await waitFor(() => expect(onModifier).toHaveBeenCalledWith(true))
    vi.restoreAllMocks()
  })

  it('réserve la correction d’une facture payée au trésorier', () => {
    role.courant = 'resp_location'
    render(<ModifierSejour sejour={sejour} facture={facture} onModifier={() => {}} />)
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
    expect(screen.getByText(/seul le trésorier/)).toBeInTheDocument()
  })

  it('ne fait rien si la réouverture est refusée', async () => {
    role.courant = 'tresorier'
    const onModifier = vi.fn()
    vi.spyOn(window, 'confirm').mockReturnValue(false)
    render(<ModifierSejour sejour={sejour} facture={facture} onModifier={onModifier} />)

    await userEvent.click(screen.getByRole('button', { name: /réouvrir le séjour/ }))

    expect(onModifier).not.toHaveBeenCalled()
    vi.restoreAllMocks()
  })
})
