import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import axe from 'axe-core'
import { http, HttpResponse } from 'msw'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { server } from './test/server'
import { ConfirmationDates } from './components/gardien/ConfirmationDates'
import { Encaissement } from './components/gardien/Encaissement'
import { Recapitulatif } from './components/gardien/Recapitulatif'
import { ReservationGardien } from './components/gardien/ReservationGardien'
import { SuccesPage } from './components/gardien/SuccesPage'
import { SejoursFactures } from './components/responsable/SejoursFactures'

vi.mock('./contexts/AuthContext', () => ({ useAuth: () => ({ user: { roles: ['tresorier'] }, loading: false }) }))

const BASE = '/wp-json/locagest/v1'
const sejour = {
  id: 1, statut: 'PLANIFIE', date_debut: '2027-03-06', date_fin: '2027-03-08', categories: [],
  nom_locataire: 'Jean Dupont', email_locataire: 'jean@exemple.test', facture_active: 'FAC-2027-001', facture_statut: 'EMISE',
}
const facture = { id: 1, sejour_id: 1, numero: 'FAC-2027-001', statut: 'EMISE', montant_total: 100, solde: 100 }

const preparer = (surcharge: Record<string, unknown> = {}) => server.use(
  http.get(`${BASE}/sejours`, () => HttpResponse.json({ items: [sejour], total: 1, page: 0, size: 25 })),
  http.get(`${BASE}/sejours/1`, () => HttpResponse.json(sejour)),
  http.get(`${BASE}/sejours/1/lignes`, () => HttpResponse.json([])),
  http.get(`${BASE}/sejours/1/paiements`, () => HttpResponse.json([])),
  http.get(`${BASE}/sejours/1/bons`, () => HttpResponse.json({ acompte_defaut: 0, acompte: 0, bons: [] })),
  http.get(`${BASE}/sejours/1/facture`, () => HttpResponse.json({ ...facture, ...surcharge })),
)

async function violations() {
  await waitFor(() => expect(screen.queryByText(/Chargement|Calcul de/)).not.toBeInTheDocument())
  const resultat = await axe.run(document.body, {
    runOnly: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'],
    rules: { 'color-contrast': { enabled: false } },
  })
  return resultat.violations.map((v) => `${v.id} : ${v.nodes.map((n) => n.html).join(' | ')}`)
}

describe('accessibilité de la facturation', () => {
  afterEach(() => vi.restoreAllMocks())

  it('réservation, confirmation de dates, encaissement et succès', async () => {
    preparer()
    const reservation = render(<ReservationGardien sejourId="1" />)
    expect(await violations()).toEqual([])
    reservation.unmount()

    const dates = render(
      <ConfirmationDates sejourId="1" confirme={false} onConfirmer={() => {}} onRetour={() => {}}><p>Saisie</p></ConfirmationDates>,
    )
    await screen.findByRole('alert')
    expect(await violations()).toEqual([])
    dates.unmount()

    const encaissement = render(<Encaissement sejourId="1" onNavigate={() => {}} />)
    await screen.findByRole('heading', { name: /Photo du chèque \(obligatoire\)/ })
    expect(await violations()).toEqual([])
    encaissement.unmount()

    render(<SuccesPage onNavigate={() => {}} facture={null} />)
    expect(await violations()).toEqual([])
  })

  it('récapitulatif : confirmation annoncée et focalisée après établissement sans envoi', async () => {
    preparer({ correction_ouverte: true })
    server.use(http.post(`${BASE}/sejours/1/facture`, () => HttpResponse.json(facture)))
    render(<Recapitulatif sejourId="1" onNavigate={() => {}} />)
    await screen.findByRole('group', { name: /Destinataire/ })
    expect(await violations()).toEqual([])

    await userEvent.click(screen.getByRole('button', { name: 'Établir sans envoyer' }))

    const confirmation = await screen.findByText(/établie, sans envoi/)
    await waitFor(() => expect(confirmation.closest('output')).toHaveFocus())
  })

  it('virement reçu : bouton nommé, confirmation annoncée et focalisée', async () => {
    preparer()
    server.use(http.post(`${BASE}/sejours/1/facture/regler`, () => HttpResponse.json(facture)))
    vi.spyOn(window, 'confirm').mockReturnValue(true)
    render(<SejoursFactures />)
    const bouton = await screen.findByRole('button', { name: /^Virement reçu ?, Jean Dupont$/ })
    expect(await violations()).toEqual([])

    await userEvent.click(bouton)

    const confirmation = await screen.findByText(/Virement enregistré/)
    await waitFor(() => expect(confirmation).toHaveFocus())
  })
})
