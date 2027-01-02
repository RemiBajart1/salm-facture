import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { Recapitulatif } from '../Recapitulatif'

const role = { courant: 'resp_location' }
vi.mock('../../../contexts/AuthContext', () => ({ useAuth: () => ({ user: { roles: [role.courant] }, loading: false }) }))

const BASE = '/wp-json/locagest/v1/sejours/1'

const preparer = (facture: Record<string, unknown> | null) => {
  server.use(
    http.get(BASE, () => HttpResponse.json({ id: 1, statut: 'PLANIFIE', date_debut: '2027-01-01', date_fin: '2027-01-03', categories: [] })),
    http.get(`${BASE}/lignes`, () => HttpResponse.json([])),
    http.get(`${BASE}/paiements`, () => HttpResponse.json([])),
    http.get(`${BASE}/facture`, () => facture
      ? HttpResponse.json({ id: 1, sejour_id: 1, numero: 'FAC-2027-001', statut: 'EMISE', montant_total: 100, solde: 100, ...facture })
      : new HttpResponse(null, { status: 404 })),
  )
  const onNavigate = vi.fn()
  render(<Recapitulatif sejourId="1" onNavigate={onNavigate} />)
  return onNavigate
}

describe('Facture et correction', () => {
  afterEach(() => vi.restoreAllMocks())

  it('propose d’envoyer la facture, sans notion de proforma', async () => {
    preparer(null)
    expect(await screen.findByRole('button', { name: 'Envoyer la facture' })).toBeInTheDocument()
    expect(screen.queryByText(/proforma/i)).not.toBeInTheDocument()
  })

  it('avertit après 4 heures puis ouvre la correction', async () => {
    const confirmer = vi.spyOn(window, 'confirm').mockReturnValue(true)
    server.use(http.post(`${BASE}/facture/correction`, () => HttpResponse.json({})))
    const onNavigate = preparer({ correction_tardive: true })

    expect(await screen.findByRole('button', { name: /Encaisser/ })).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: 'Corriger la facture' }))

    expect(confirmer).toHaveBeenCalledWith(expect.stringContaining('plus de 4 heures'))
    expect(confirmer).toHaveBeenCalledWith(expect.stringContaining('annulera et la remplacera'))
    expect(onNavigate).toHaveBeenCalledWith('coordonnees')
  })

  it('ne propose pas au gardien de corriger une facture payée', async () => {
    preparer({ statut: 'PAYEE', solde: 0 })
    expect(await screen.findByText(/payée/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Corriger la facture' })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Encaisser/ })).not.toBeInTheDocument()
  })

  it('suspend l’encaissement pendant la correction et permet d’abandonner', async () => {
    preparer({ correction_ouverte: true })
    expect(await screen.findByRole('button', { name: 'Abandonner la correction' })).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Encaisser/ })).not.toBeInTheDocument()
  })

  it('déduit l’acompte facturé sans recompter son paiement', async () => {
    preparer(null)
    server.use(
      http.get(`${BASE}/lignes`, () => HttpResponse.json([
        { id: 1, type_ligne: 'HEBERGEMENT', libelle: 'Nuit', prix_total: 1000 },
        { id: 2, type_ligne: 'ACOMPTE', libelle: 'Acompte versé – facture FAC-2026-009 du 01/12/2026', prix_total: -300 },
      ])),
      http.get(`${BASE}/paiements`, () => HttpResponse.json([
        { id: 2, type: 'ACOMPTE', montant: '300.00', mode: 'CHEQUE', date_paiement: '2026-12-01' },
      ])),
    )
    expect(await screen.findByText(/Acompte versé – facture FAC-2026-009/)).toBeInTheDocument()
    expect(screen.getByText('TOTAL DÛ').nextSibling).toHaveTextContent('700,00')
    expect(screen.queryByText('Déjà réglé')).not.toBeInTheDocument()
  })

  it('affiche l’historique avec la facture annulée et remplacée', async () => {
    server.use(http.get(`${BASE}/factures`, () => HttpResponse.json([
      { id: 1, numero: 'FAC-2027-001', type: 'ACOMPTE', statut: 'INVALIDE', montant_total: 300, date_emission: '2027-01-01', remplacee_par: 'FAC-2027-002', avoirs: [] },
    ])))
    preparer(null)
    expect(await screen.findByText(/annulée et remplacée par FAC-2027-002/)).toBeInTheDocument()
  })
})
