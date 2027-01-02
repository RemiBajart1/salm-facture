import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { SaisieSupplements } from '../SaisieSupplements'
import { adminApi, sejourApi } from '../../../services/api'

vi.mock('../../../hooks/useSejour', () => {
  const sejour = { id: '1', nbNuits: 2 }
  return { useSejourByIdOrCurrent: () => ({ sejour }) }
})

describe('SaisieSupplements — saisie libre', () => {
  const onNavigate = vi.fn()

  beforeEach(() => {
    vi.restoreAllMocks()
    onNavigate.mockClear()
    vi.spyOn(adminApi, 'getItems').mockResolvedValue([])
    vi.spyOn(sejourApi, 'getLignes').mockResolvedValue([])
    vi.spyOn(sejourApi, 'getFacture').mockRejectedValue(new Error('aucune'))
    vi.spyOn(sejourApi, 'addSupplement').mockResolvedValue(undefined as never)
  })

  const suivant = () => userEvent.click(screen.getByRole('button', { name: /Suivant/ }))

  it('ignore le signe moins et avertit', async () => {
    render(<SaisieSupplements onNavigate={onNavigate} sejourId="1" />)
    const montant = await screen.findByLabelText('Montant estimé (€)')
    await userEvent.type(montant, '-12,50')
    expect(montant).toHaveValue('12,50')
    expect(screen.getByRole('alert')).toHaveTextContent('négatif')
  })

  it('refuse une ligne sans description au lieu de l’oublier', async () => {
    render(<SaisieSupplements onNavigate={onNavigate} sejourId="1" />)
    await userEvent.type(await screen.findByLabelText('Montant estimé (€)'), '12')
    await suivant()
    expect(screen.getByLabelText('Description')).toHaveAccessibleDescription(/Ajoutez une description/)
    expect(sejourApi.addSupplement).not.toHaveBeenCalled()
    expect(onNavigate).not.toHaveBeenCalled()
  })

  it('refuse une ligne sans montant', async () => {
    render(<SaisieSupplements onNavigate={onNavigate} sejourId="1" />)
    await userEvent.type(await screen.findByLabelText('Description'), 'Drap taché')
    await suivant()
    expect(screen.getByLabelText('Montant estimé (€)')).toHaveAccessibleDescription(/Indiquez un montant/)
    expect(onNavigate).not.toHaveBeenCalled()
  })

  it('envoie le montant saisi avec une virgule', async () => {
    render(<SaisieSupplements onNavigate={onNavigate} sejourId="1" />)
    await userEvent.type(await screen.findByLabelText('Description'), 'Drap taché')
    await userEvent.type(screen.getByLabelText('Montant estimé (€)'), '12,5')
    await suivant()
    expect(sejourApi.addSupplement).toHaveBeenCalledWith('1', { designation: 'Drap taché', quantite: 1, prixUnitaire: 12.5 })
  })
})
