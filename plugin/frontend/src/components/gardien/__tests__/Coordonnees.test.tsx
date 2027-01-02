import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { FilAriane } from '../../common/FilAriane'
import { SaisieCoordonnees } from '../SaisieCoordonnees'

const BASE = '/wp-json/locagest/v1/sejours/1'

const preparer = (facture: Record<string, unknown> | null = null) => {
  const envoi = vi.fn()
  server.use(
    http.get(BASE, () => HttpResponse.json({ id: 1, statut: 'PLANIFIE', date_debut: '2027-01-01', date_fin: '2027-01-03', locataire_nom_snapshot: 'Famille Exemple', locataire_adresse_snapshot: '1 rue Ancienne', categories: [] })),
    http.get(`${BASE}/facture`, () => facture ? HttpResponse.json({ id: 1, sejour_id: 1, ...facture }) : new HttpResponse(null, { status: 404 })),
    http.patch(`${BASE}/coordonnees`, async ({ request }) => {
      envoi(await request.json())
      return HttpResponse.json({})
    }),
  )
  const onNavigate = vi.fn()
  render(<SaisieCoordonnees sejourId="1" onNavigate={onNavigate} />)
  return { onNavigate, envoi }
}

describe('Coordonnées', () => {
  it('enregistre l’adresse corrigée avant de passer aux participants', async () => {
    const { onNavigate, envoi } = preparer()
    const champ = await screen.findByLabelText(/^Adresse de facturation/)
    await waitFor(() => expect(champ).toHaveValue('1 rue Ancienne'))

    await userEvent.clear(champ)
    await userEvent.type(champ, '2 avenue Nouvelle')
    await userEvent.click(screen.getByRole('button', { name: /Participants/ }))

    await waitFor(() => expect(onNavigate).toHaveBeenCalledWith('personnes'))
    expect(envoi).toHaveBeenCalledWith({ adresse: '2 avenue Nouvelle', code_postal: '', ville: '', telephone: '' })
  })

  it('enregistre le code postal, la ville et le téléphone', async () => {
    const { onNavigate, envoi } = preparer()
    const champ = await screen.findByLabelText(/^Adresse de facturation/)
    await waitFor(() => expect(champ).toHaveValue('1 rue Ancienne'))

    await userEvent.type(screen.getByLabelText('Code postal'), '67130')
    await userEvent.type(screen.getByLabelText('Ville'), 'Grandfontaine')
    await userEvent.type(screen.getByLabelText('Téléphone'), '06 12 34 56 78')
    await userEvent.click(screen.getByRole('button', { name: /Participants/ }))

    await waitFor(() => expect(onNavigate).toHaveBeenCalledWith('personnes'))
    expect(envoi).toHaveBeenCalledWith({ adresse: '1 rue Ancienne', code_postal: '67130', ville: 'Grandfontaine', telephone: '06 12 34 56 78' })
  })

  it('ne bloque pas quand l’adresse est vidée', async () => {
    const { onNavigate, envoi } = preparer()
    const champ = await screen.findByLabelText(/^Adresse de facturation/)
    await waitFor(() => expect(champ).toHaveValue('1 rue Ancienne'))

    await userEvent.clear(champ)
    expect(screen.getByText(/doit porter une adresse/)).toBeInTheDocument()
    await userEvent.click(screen.getByRole('button', { name: /Participants/ }))

    await waitFor(() => expect(onNavigate).toHaveBeenCalledWith('personnes'))
    expect(envoi).toHaveBeenCalledWith({ adresse: '', code_postal: '', ville: '', telephone: '' })
  })

  it('ne modifie rien quand la facture est établie', async () => {
    const { onNavigate, envoi } = preparer({ statut: 'EMISE' })
    const champ = await screen.findByLabelText(/^Adresse de facturation/)
    await waitFor(() => expect(champ).toHaveAttribute('readonly'))

    await userEvent.click(screen.getByRole('button', { name: /Participants/ }))

    expect(onNavigate).toHaveBeenCalledWith('personnes')
    expect(envoi).not.toHaveBeenCalled()
  })
})

describe('Fil d’Ariane', () => {
  it('nomme les quatre étapes, marque la courante et permet de revenir en arrière', async () => {
    const onNavigate = vi.fn()
    render(<FilAriane step="supplements" onNavigate={onNavigate} />)

    const etapes = screen.getAllByRole('listitem')
    expect(etapes.map((e) => e.textContent)).toEqual(['✓Coordonnées (terminée)', '✓Participants (terminée)', '3Suppléments', '4Récapitulatif'])
    expect(etapes[2]).toHaveAttribute('aria-current', 'step')
    expect(screen.queryByRole('button', { name: 'Récapitulatif' })).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: /Coordonnées/ }))
    expect(onNavigate).toHaveBeenCalledWith('coordonnees')
  })
})
