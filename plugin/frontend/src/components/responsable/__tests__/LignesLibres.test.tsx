import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { LignesLibres } from '../LignesLibres'
import { adminApi } from '../../../services/api'
import type { LigneSejour } from '../../../types'

const ligne: LigneSejour = {
  id: '7', typeLigne: 'LIBRE', statut: 'A_CONFIRMER', designation: 'Drap taché',
  quantite: 1, prixUnitaire: 5, montant: 5,
}

describe('LignesLibres — montant validé', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    vi.spyOn(adminApi, 'promouvoirLigne').mockResolvedValue(undefined)
  })

  const afficher = async (verrouille: boolean) => {
    vi.spyOn(adminApi, 'getLignesLibres').mockResolvedValue([{ ...ligne, montantVerrouille: verrouille }])
    render(<LignesLibres />)
    return screen.findByLabelText(/Montant validé/)
  }
  const valider = () => userEvent.click(screen.getByRole('button', { name: /Valider/ }))

  it('préremplit le montant du gardien, validable tel quel', async () => {
    const champ = await afficher(false)
    expect(champ).toHaveValue('5,00')
    await valider()
    expect(adminApi.promouvoirLigne).toHaveBeenCalledWith('7', expect.objectContaining({ montant: 5 }))
  })

  it('envoie le montant corrigé', async () => {
    const champ = await afficher(false)
    await userEvent.clear(champ)
    await userEvent.type(champ, '8,50')
    await valider()
    expect(adminApi.promouvoirLigne).toHaveBeenCalledWith('7', expect.objectContaining({ montant: 8.5 }))
  })

  it('signale un montant vide sur le champ', async () => {
    const champ = await afficher(false)
    await userEvent.clear(champ)
    await valider()
    expect(champ).toHaveAccessibleDescription(/Indiquez un montant/)
    expect(adminApi.promouvoirLigne).not.toHaveBeenCalled()
  })

  it('verrouille le montant quand la facture est établie', async () => {
    const champ = await afficher(true)
    expect(champ).toBeDisabled()
    expect(champ).toHaveAccessibleDescription(/montant figé/)
    expect(screen.getByText(/montant figé/)).toBeInTheDocument()
    await valider()
    expect(adminApi.promouvoirLigne).toHaveBeenCalledWith('7', expect.objectContaining({ montant: undefined }))
  })
})
