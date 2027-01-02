import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../test/server'
import { casePlanning } from './CalendrierPlanning'
import { PlanningReservations } from './PlanningReservations'
import type { Sejour } from '../../types'

const BASE = '/wp-json/locagest/v1'
const sejour = { id: '1', statut: 'PLANIFIE', dateArrivee: '2027-01-08', dateDepart: '2027-01-10', gardiens: [] } as unknown as Sejour
const creneau = { id: '1', nom: 'Paul M.', arrivee: '2027-01-22 18:00', depart: '2027-01-24 18:00', aMoi: false, modifiable: false }

describe('calendrier du planning', () => {
  beforeEach(() => { vi.useFakeTimers({ toFake: ['Date'], now: new Date('2027-01-02T10:00:00') }) })
  afterEach(() => { vi.useRealTimers() })

  it('dit l’occupation et signale le gardien manquant autrement que par la couleur', () => {
    const jour = casePlanning('2027-01-09', [sejour], [])

    expect(jour.description).toBe('réservé, Pas encore de gardien')
    expect(jour.coin).toBe('!')
  })

  it('distingue un gardien prévu d’un gardien seulement disponible', () => {
    const avecGarde = { ...sejour, gardiens: [{ id: '7', nom: 'Marie D.' }] }

    expect(casePlanning('2027-01-09', [avecGarde], []).coin).toBe('✓')
    expect(casePlanning('2027-01-23', [], [creneau])).toMatchObject({ coin: 'G', description: 'libre, disponible : Paul M.' })
  })

  it('montre qu’un gardien est disponible un jour où il en manque un', () => {
    const libre = { ...creneau, arrivee: '2027-01-09 10:00', depart: '2027-01-09 18:00' }

    expect(casePlanning('2027-01-09', [sejour], [libre]).coin).toBe('!G')
  })

  it('bascule de la liste au calendrier et détaille le jour choisi', async () => {
    server.use(
      http.get(`${BASE}/reservations-garde`, () => HttpResponse.json([{ ...creneau, id: 1, a_moi: false, modifiable: false }])),
      http.get(`${BASE}/sejours`, () => HttpResponse.json({ items: [], total: 0, page: 0, size: 100 })),
    )
    render(<PlanningReservations gardien />)
    await screen.findByText(/Paul M. disponible/)

    await userEvent.click(screen.getByRole('radio', { name: 'Calendrier' }))
    await userEvent.click(screen.getByRole('button', { name: /23 janvier : libre, disponible : Paul M./ }))

    const titre = screen.getByRole('heading', { level: 2 })
    await waitFor(() => expect(titre).toHaveFocus())
    expect(screen.getByText(/Paul M. disponible/)).toBeInTheDocument()
  })
})
