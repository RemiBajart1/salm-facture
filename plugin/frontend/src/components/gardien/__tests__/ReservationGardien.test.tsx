import { render, screen } from '@testing-library/react'
import { http, HttpResponse } from 'msw'
import { describe, expect, it } from 'vitest'
import { server } from '../../../test/server'
import { ReservationGardien } from '../ReservationGardien'

const sejour = {
  id: 1, statut: 'PLANIFIE', date_debut: '2027-03-05', date_fin: '2027-03-07', nb_nuits: 2,
  locataire_nom_snapshot: 'Dupont', min_personnes_total: 40, notes: 'Clé chez le voisin',
  categories: [{ id: 1, nom_snapshot: 'Adulte', prix_nuit_snapshot: 18, nb_previsionnel: 30 }],
}

function repondre(bons: unknown[]) {
  server.use(
    http.get('/wp-json/locagest/v1/sejours/1', () => HttpResponse.json(sejour)),
    http.get('/wp-json/locagest/v1/sejours/1/lignes', () => HttpResponse.json([])),
    http.get('/wp-json/locagest/v1/sejours/1/bons', () =>
      HttpResponse.json({ acompte_defaut: 720, acompte: 720, bons })),
  )
}

describe('ReservationGardien', () => {
  it('affiche la réservation et le bon valide sans aucune action de modification', async () => {
    repondre([{ numero: 'BR-2027-001', date_generation: '2027-01-02 10:00:00', montant_acompte: 500, valide: true, pdf_url: '/bon.pdf' }])
    render(<ReservationGardien sejourId="1" />)

    expect(await screen.findByRole('link', { name: /BR-2027-001/ })).toHaveAttribute('href', '/bon.pdf')
    expect(screen.getByText('Dupont')).toBeInTheDocument()
    expect(screen.getByText('Clé chez le voisin')).toBeInTheDocument()
    expect(screen.getByText('30')).toBeInTheDocument()
    expect(screen.queryByRole('button')).not.toBeInTheDocument()
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument()
  })

  it("signale l'absence de bon", async () => {
    repondre([])
    render(<ReservationGardien sejourId="1" />)

    expect(await screen.findByText(/Aucun bon/)).toBeInTheDocument()
  })
})
