import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { Encaissement } from '../Encaissement'

const BASE = '/wp-json/locagest/v1'
const photo = (nom: string) => new File(['x'], nom, { type: 'image/jpeg' })

async function afficher() {
  server.use(http.get(`${BASE}/sejours/1/facture`, () => HttpResponse.json({ id: 1, montant_total: 100, solde: 100 })))
  render(<Encaissement sejourId="1" onNavigate={() => {}} />)
  await screen.findByRole('button', { name: 'Prendre une photo' })
}

describe('Encaissement — photo du chèque', () => {
  it("propose l'appareil photo sans sélection multiple, et la galerie sans capture", async () => {
    await afficher()
    const appareil = screen.getByTestId('photo-appareil')
    expect(appareil).toHaveAttribute('capture', 'environment')
    expect(appareil).not.toHaveAttribute('multiple')
    expect(screen.getByTestId('photo-galerie')).not.toHaveAttribute('capture')
    expect(screen.getByTestId('photo-galerie')).toHaveAttribute('multiple')
  })

  it('relie chaque bouton à son champ', async () => {
    await afficher()
    const appareil = vi.spyOn(screen.getByTestId('photo-appareil'), 'click')
    const galerie = vi.spyOn(screen.getByTestId('photo-galerie'), 'click')

    await userEvent.click(screen.getByRole('button', { name: 'Prendre une photo' }))
    expect(appareil).toHaveBeenCalledTimes(1)
    expect(galerie).not.toHaveBeenCalled()

    await userEvent.click(screen.getByRole('button', { name: 'Choisir dans la galerie' }))
    expect(galerie).toHaveBeenCalledTimes(1)
  })

  it('cumule les photos des deux sources et permet de les retirer', async () => {
    await afficher()
    await userEvent.upload(screen.getByTestId('photo-appareil'), photo('image.jpg'))
    await userEvent.upload(screen.getByTestId('photo-galerie'), photo('verso.jpg'))

    expect(screen.getAllByRole('listitem')).toHaveLength(2)
    expect(screen.getByRole('button', { name: /Confirmer l'encaissement/ })).toBeEnabled()

    await userEvent.click(screen.getByRole('button', { name: 'Retirer la photo 1' }))
    await userEvent.click(screen.getByRole('button', { name: 'Retirer la photo 1' }))

    expect(screen.queryByRole('listitem')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Ajoutez la photo du chèque' })).toBeDisabled()
  })
})
