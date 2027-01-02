import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { GardienPage } from './GardienPage'
import type { GardienStep } from './GardienPage'

// Seul l'enchaînement des écrans est testé : ils sont remplacés par de simples boutons.
vi.mock('../components/gardien/AccueilGardien', () => ({
  AccueilGardien: ({ onSelectSejour }: { onSelectSejour: (id: string) => void }) =>
    <button type="button" onClick={() => onSelectSejour('1')}>Ouvrir le séjour</button>,
}))
vi.mock('../components/gardien/ConfirmationDates', () => ({
  ConfirmationDates: ({ children }: { children: React.ReactNode }) => children,
}))
vi.mock('../components/gardien/SaisieCoordonnees', () => ({
  SaisieCoordonnees: ({ onNavigate }: { onNavigate: (s: GardienStep) => void }) =>
    <button type="button" onClick={() => onNavigate('encaissement')}>Aller encaisser</button>,
}))
vi.mock('../components/gardien/Encaissement', () => ({
  Encaissement: ({ onNavigate, onReglee }: { onNavigate: (s: GardienStep) => void; onReglee: (f: object) => void }) =>
    <button type="button" onClick={() => { onReglee({}); onNavigate('succes') }}>Confirmer</button>,
}))
vi.mock('../components/gardien/SuccesPage', () => ({ SuccesPage: () => <p>Paiement enregistré</p> }))
vi.mock('../components/common/LienNouveautes', () => ({ LienNouveautes: () => null }))

describe('« précédent » après un encaissement', () => {
  it("revient à l'accueil sans rouvrir l'encaissement", async () => {
    render(<GardienPage />)
    await userEvent.click(screen.getByRole('button', { name: 'Ouvrir le séjour' }))
    await userEvent.click(screen.getByRole('button', { name: 'Aller encaisser' }))
    await userEvent.click(screen.getByRole('button', { name: 'Confirmer' }))
    screen.getByText('Paiement enregistré')

    window.history.back()

    expect(await screen.findByRole('button', { name: 'Ouvrir le séjour' })).toBeTruthy()
    await waitFor(() => expect(window.history.state?.locagest?.rang ?? 0).toBe(0))
    expect(screen.queryByRole('button', { name: 'Confirmer' })).toBeNull()
  })
})
