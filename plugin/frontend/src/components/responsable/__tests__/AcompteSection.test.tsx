import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { AcompteSection } from '../AcompteSection'
import { acompteApi } from '../../../services/api'
import type { Sejour } from '../../../types'

const BASE = '/wp-json/locagest/v1'
const sejour = { id: '1' } as Sejour
const virement = { id: 3, type: 'ACOMPTE', montant: '500.00', mode: 'VIREMENT', date_paiement: '2026-01-02', reference: 'VIR-9', nb_photos: 0 }

const repondre = (reponse: object) =>
  server.use(http.get(`${BASE}/sejours/1/acompte`, () => HttpResponse.json({ montant_propose: 720, modifiable: true, acompte: null, ...reponse })))

const afficher = (estTresorier = false, onChange = vi.fn()) =>
  render(<AcompteSection sejour={sejour} estTresorier={estTresorier} onChange={onChange} />)

vi.mock('../../../utils/photo', () => ({ reduirePhoto: async (f: File) => f, FormatPhotoError: class extends Error {} }))

describe('AcompteSection', () => {
  it('joint la photo du chèque choisie avec le module commun', async () => {
    URL.createObjectURL = vi.fn(() => 'blob:apercu')
    URL.revokeObjectURL = vi.fn()
    repondre({})
    // Vitest ne sait pas sérialiser un fichier jsdom dans une requête : on observe l'appel à l'API.
    const enregistrer = vi.spyOn(acompteApi, 'enregistrer').mockReturnValue(new Promise(() => {}))
    afficher()
    const photo = new File(['x'], 'cheque.jpg', { type: 'image/jpeg' })

    await userEvent.upload(await screen.findByLabelText(/Prendre une photo/), photo)
    await screen.findByRole('button', { name: 'Retirer la photo 1' })
    await userEvent.click(screen.getByRole('button', { name: 'Confirmer la réception' }))

    expect(enregistrer).toHaveBeenCalledWith(expect.anything(), expect.objectContaining({ photos: [photo] }))
    enregistrer.mockRestore()
  })

  it('propose le montant du bon et enregistre la réception', async () => {
    repondre({})
    let recu: FormData | undefined
    server.use(http.post(`${BASE}/sejours/1/acompte`, async ({ request }) => {
      recu = await request.formData()
      return HttpResponse.json({ montant_propose: 720, modifiable: true, facture: 'FAC-2026-001', email_envoye: true, acompte: { ...virement, mode: 'CHEQUE', montant: '720.00', reference: '123' } })
    }))
    const onChange = vi.fn()
    afficher(false, onChange)

    expect(await screen.findByLabelText('Montant reçu (€)')).toHaveValue('720')
    await userEvent.type(screen.getByLabelText('N° du chèque (facultatif)'), '123')
    await userEvent.click(screen.getByRole('button', { name: 'Confirmer la réception' }))

    expect(await screen.findByText(/Acompte enregistré : facture/)).toHaveFocus()
    expect(recu?.get('montant')).toBe('720')
    expect(recu?.get('mode')).toBe('CHEQUE')
    expect(recu?.get('reference')).toBe('123')
    expect(onChange).toHaveBeenCalled()
  })

  it('ne propose le virement qu\'au trésorier', async () => {
    repondre({})
    afficher()
    await screen.findByLabelText('Montant reçu (€)')
    expect(screen.queryByRole('option', { name: 'Virement' })).not.toBeInTheDocument()
  })

  it('laisse un acompte facturé en lecture seule au resp. location', async () => {
    repondre({ acompte: virement })
    afficher()
    expect(await screen.findByText(/par virement n° VIR-9/)).toBeInTheDocument()
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
  })

  it('fige la saisie dès qu\'une facture existe', async () => {
    repondre({ modifiable: false, acompte: virement })
    afficher(true)
    expect(await screen.findByText(/Reçu le 02\/01\/2026/)).toBeInTheDocument()
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
  })

  it('supprime l\'acompte après confirmation', async () => {
    repondre({ acompte: virement })
    server.use(http.delete(`${BASE}/sejours/1/acompte`, () => HttpResponse.json({ montant_propose: 720, modifiable: true, acompte: null })))
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    afficher(true)

    await userEvent.click(await screen.findByRole('button', { name: "Supprimer l'acompte" }))

    expect(await screen.findByText('Réception non confirmée.')).toBeInTheDocument()
  })
})
