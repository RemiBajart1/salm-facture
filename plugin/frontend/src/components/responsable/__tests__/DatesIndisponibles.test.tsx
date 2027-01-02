import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { handlers } from '../../../mocks/handlers'
import { server } from '../../../test/server'
import { PeriodesIndisponibles } from '../../gardien/PeriodesIndisponibles'
import { DatesIndisponibles } from '../DatesIndisponibles'

describe('dates indisponibles', () => {
  it('bloque des dates et prévient des séjours déjà réservés', async () => {
    server.use(...handlers)
    render(<DatesIndisponibles />)
    await screen.findByRole('table')

    await userEvent.type(screen.getByLabelText('Du *'), '2027-04-03')
    await userEvent.type(screen.getByLabelText('Au *'), '2027-04-04')
    await userEvent.type(screen.getByLabelText(/Motif/), 'Assemblée')
    await userEvent.click(screen.getByRole('button', { name: 'Bloquer ces dates' }))

    expect(await screen.findByText(/1 séjour\(s\) déjà réservé\(s\)/)).toBeInTheDocument()
    expect(screen.getByLabelText(/Motif/)).toHaveValue('')
  })

  it('modifie puis supprime une période', async () => {
    server.use(...handlers)
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    render(<DatesIndisponibles />)

    await userEvent.click(await screen.findByRole('button', { name: /Modifier la période/ }))
    expect(screen.getByLabelText(/Motif/)).toHaveValue('Travaux de printemps')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer la modification' }))
    expect(await screen.findByText('Période enregistrée.')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: /Supprimer la période/ }))
    expect(await screen.findByText('Période supprimée.')).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Dates indisponibles' })).toHaveFocus()
  })

  it('marque le motif composé d’espaces au lieu de l’envoyer', async () => {
    server.use(...handlers)
    render(<DatesIndisponibles />)

    await userEvent.type(screen.getByLabelText('Du *'), '2030-04-03')
    await userEvent.type(screen.getByLabelText('Au *'), '2030-04-04')
    await userEvent.type(screen.getByLabelText(/Motif/), '   ')
    await userEvent.click(screen.getByRole('button', { name: 'Bloquer ces dates' }))

    expect(screen.getByLabelText(/Motif/)).toHaveAttribute('aria-invalid', 'true')
    expect(screen.getByLabelText(/Motif/)).toHaveFocus()
    expect(screen.queryByText(/Période enregistrée/)).not.toBeInTheDocument()
  })

  it('montre le motif aux gardiens', async () => {
    server.use(...handlers)
    render(<PeriodesIndisponibles />)

    expect(await screen.findByText(/Travaux de printemps/)).toBeInTheDocument()
  })
})
