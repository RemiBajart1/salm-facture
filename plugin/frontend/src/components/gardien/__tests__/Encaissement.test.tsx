import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { Encaissement } from '../Encaissement'

vi.mock('../../../utils/photo', () => ({ reduirePhoto: async (f: File) => f, FormatPhotoError: class extends Error {} }))

const BASE = '/wp-json/locagest/v1'
const photo = (nom: string) => new File(['x'], nom, { type: 'image/jpeg' })

async function afficher() {
  server.use(http.get(`${BASE}/sejours/1/facture`, () => HttpResponse.json({ id: 1, montant_total: 100, solde: 100 })))
  render(<Encaissement sejourId="1" onNavigate={() => {}} />)
  await screen.findByLabelText(/Prendre une photo/)
}

const appareil = () => screen.getByLabelText(/Prendre une photo/)
const galerie = () => screen.getByLabelText(/Choisir dans la galerie/)

describe('Encaissement — photo du chèque', () => {
  beforeEach(() => {
    URL.createObjectURL = vi.fn(() => 'blob:apercu')
    URL.revokeObjectURL = vi.fn()
  })

  it("propose l'appareil photo sans sélection multiple, et la galerie sans capture", async () => {
    await afficher()
    expect(appareil()).toHaveAttribute('capture', 'environment')
    expect(appareil()).not.toHaveAttribute('multiple')
    expect(galerie()).not.toHaveAttribute('capture')
    expect(galerie()).toHaveAttribute('multiple')
  })

  it('cumule les photos des deux sources et permet de les retirer', async () => {
    await afficher()
    await userEvent.upload(appareil(), photo('image.jpg'))
    await userEvent.upload(galerie(), photo('verso.jpg'))

    expect(screen.getAllByRole('listitem')).toHaveLength(2)
    expect(screen.getByRole('button', { name: /Confirmer l'encaissement/ })).toBeEnabled()

    await userEvent.click(screen.getByRole('button', { name: 'Retirer la photo 1' }))
    expect(screen.getByRole('button', { name: 'Retirer la photo 1' })).toHaveFocus()
    await userEvent.click(screen.getByRole('button', { name: 'Retirer la photo 1' }))
    expect(appareil()).toHaveFocus()

    expect(screen.queryByRole('listitem')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Ajoutez la photo du chèque' })).toBeDisabled()
  })
})
