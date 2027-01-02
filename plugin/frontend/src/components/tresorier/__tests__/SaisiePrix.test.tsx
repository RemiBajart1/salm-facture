import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { TarifsPersonne } from '../TarifsPersonne'
import { ItemsSupplements } from '../ItemsSupplements'
import { ConfigSite } from '../ConfigSite'
import { adminApi } from '../../../services/api'

beforeEach(() => {
  vi.restoreAllMocks()
  vi.spyOn(adminApi, 'getTarifs').mockResolvedValue([])
  vi.spyOn(adminApi, 'getItems').mockResolvedValue([])
  vi.spyOn(adminApi, 'getConfig').mockResolvedValue([{ cle: 'taxe_adulte_nuit', valeur: '0.88' }])
})

describe('Saisie des prix et réglages', () => {
  it.each([
    ['tarif', <TarifsPersonne />, 'createTarif' as const],
    ['item', <ItemsSupplements />, 'createItem' as const],
  ])('%s : un prix illisible est signalé sur le champ', async (_, ecran, methode) => {
    const creer = vi.spyOn(adminApi, methode)
    render(ecran)
    const prix = await screen.findByLabelText(/Prix/)
    await userEvent.type(screen.getByLabelText(/^Nom/), 'Essai')
    await userEvent.type(prix, ',')
    await userEvent.click(screen.getByRole('button', { name: /Ajouter/ }))
    expect(prix).toHaveAttribute('aria-invalid', 'true')
    expect(prix).toHaveAccessibleDescription(/prix valide/)
    expect(creer).not.toHaveBeenCalled()
  })

  it('efface le message quand l’ajout vide le champ', async () => {
    vi.spyOn(adminApi, 'createTarif').mockResolvedValue({ id: '1', nom: 'Essai', prixNuit: 5, actif: true, ordre: 1 })
    render(<TarifsPersonne />)
    const prix = await screen.findByLabelText(/Prix/)
    await userEvent.type(screen.getByLabelText(/^Nom/), 'Essai')
    await userEvent.type(prix, '-5')
    expect(screen.getByRole('alert')).toHaveTextContent('négatif')
    await userEvent.click(screen.getByRole('button', { name: /Ajouter/ }))
    expect(prix).toHaveValue('')
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('réglage numérique : refuse le vide, enregistre la virgule avec un point', async () => {
    const patch = vi.spyOn(adminApi, 'patchConfig').mockResolvedValue(undefined as never)
    render(<ConfigSite titre="Données facturation" filtre={() => true} />)
    await userEvent.click(await screen.findByRole('button', { name: /Modifier/ }))
    const champ = screen.getByLabelText(/Valeur de/)
    await userEvent.clear(champ)
    await userEvent.click(screen.getByRole('button', { name: /Enregistrer/ }))
    expect(champ).toHaveAccessibleDescription(/Indiquez un nombre/)
    expect(patch).not.toHaveBeenCalled()
    await userEvent.type(champ, '1,10{Enter}')
    expect(patch).toHaveBeenCalledWith([{ cle: 'taxe_adulte_nuit', valeur: '1.10' }])
  })
})
