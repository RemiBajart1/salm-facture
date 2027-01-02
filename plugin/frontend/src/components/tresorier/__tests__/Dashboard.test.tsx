import { describe, it, expect } from 'vitest'
import { render, screen } from '@testing-library/react'
import { handlers } from '../../../mocks/handlers'
import { server } from '../../../test/server'
import { Dashboard } from '../Dashboard'

describe('tableau de bord trésorier', () => {
  it('affiche les totaux, les factures, les poubelles et le fioul', async () => {
    server.use(...handlers)
    render(<Dashboard />)

    expect(await screen.findByText('FAC-2026-002')).toBeInTheDocument()
    expect(await screen.findByText('Séjours 2027')).toBeInTheDocument()
    expect(screen.getByText('CA 2027 prévisionnel')).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: /collecte en décembre 2026/ })).toBeInTheDocument()
    expect(screen.getByText('Recyclable')).toBeInTheDocument()
    expect(screen.getByText(/Dernier relevé/)).toHaveTextContent('21/12/2026')
  })
})
