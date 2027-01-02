import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import axe from 'axe-core'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { PaiementCarte } from '../PaiementCarte'

const URL = '*/sejours/1/paiements-cb'

function simuler(recus: unknown[], { disponible = true, nouveaux = 0 } = {}) {
  server.use(
    http.get(URL, () => HttpResponse.json({ disponible, reste_acompte: 0, reste_solde: 300 })),
    http.post(URL, async ({ request }) => {
      recus.push(await request.json())
      return HttpResponse.json({ montant: 120.5, lien: 'https://exemple.test/p', qr: 'data:image/svg+xml;base64,PHN2Zy8+' })
    }),
    http.post(`${URL}/envoyer`, async ({ request }) => {
      recus.push(await request.json())
      return new HttpResponse(null, { status: 204 })
    }),
    http.post(`${URL}/verifier`, () => HttpResponse.json({ nouveaux })),
  )
}

describe('PaiementCarte', () => {
  it('propose un montant partiel, affiche le QR code et envoie le lien', async () => {
    const recus: unknown[] = []
    simuler(recus)
    const { container } = render(<PaiementCarte sejourId="1" objet="SOLDE" peutProposer onPaiement={() => {}} />)
    const champ = await screen.findByLabelText(/Montant à payer par carte/)
    expect(champ).toHaveValue('300,00')

    await userEvent.clear(champ)
    await userEvent.type(champ, '500')
    await userEvent.click(screen.getByRole('button', { name: 'Afficher le QR code' }))
    expect(recus).toHaveLength(0)
    expect(champ).toHaveAttribute('aria-invalid', 'true')

    await userEvent.clear(champ)
    await userEvent.type(champ, '120,50')
    await userEvent.click(screen.getByRole('button', { name: 'Afficher le QR code' }))
    expect(await screen.findByRole('img', { name: /QR code pour payer/ })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /Ouvrir la page de paiement/ })).toHaveAttribute('href', 'https://exemple.test/p')

    await userEvent.click(screen.getByRole('button', { name: 'Envoyer le lien par e-mail' }))
    expect(await screen.findByText('E-mail envoyé au locataire.')).toBeInTheDocument()
    expect(recus).toEqual([{ objet: 'SOLDE', montant: 120.5 }, { objet: 'SOLDE', montant: 120.5 }])

    const resultat = await axe.run(container, { rules: { 'color-contrast': { enabled: false }, region: { enabled: false }, 'heading-order': { enabled: false } } })
    expect(resultat.violations).toEqual([])
  })

  it('signale un paiement confirmé, sans laisser proposer qui ne le peut pas', async () => {
    simuler([], { nouveaux: 1 })
    const onPaiement = vi.fn()
    render(<PaiementCarte sejourId="1" objet="SOLDE" peutProposer={false} onPaiement={onPaiement} />)

    await userEvent.click(await screen.findByRole('button', { name: 'Vérifier le paiement' }))

    expect(await screen.findByText('Paiement par carte reçu.')).toBeInTheDocument()
    expect(onPaiement).toHaveBeenCalled()
    expect(screen.queryByLabelText(/Montant à payer/)).not.toBeInTheDocument()
  })

  it('voit un paiement déjà enregistré par la notification', async () => {
    let reste = 300
    simuler([])
    server.use(http.get(URL, () => HttpResponse.json({ disponible: true, reste_acompte: 0, reste_solde: reste })))
    const onPaiement = vi.fn()
    render(<PaiementCarte sejourId="1" objet="SOLDE" peutProposer onPaiement={onPaiement} />)
    const verifier = await screen.findByRole('button', { name: 'Vérifier le paiement' })

    await userEvent.click(verifier)
    expect(await screen.findByText(/Aucun nouveau paiement/)).toBeInTheDocument()
    // La facture est relue même sans nouveauté : le paiement a pu précéder l'ouverture de l'écran.
    expect(onPaiement).toHaveBeenCalledTimes(1)

    reste = 0
    await userEvent.click(verifier)
    expect(await screen.findByText('Paiement par carte reçu.')).toBeInTheDocument()
    expect(onPaiement).toHaveBeenCalledTimes(2)
  })

  it("n'apparaît pas sans configuration HelloAsso", async () => {
    simuler([], { disponible: false })
    const { container } = render(<PaiementCarte sejourId="1" objet="SOLDE" peutProposer onPaiement={() => {}} />)
    await new Promise((r) => setTimeout(r, 50))
    expect(container).toBeEmptyDOMElement()
  })
})
