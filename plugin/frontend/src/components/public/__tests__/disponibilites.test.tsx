import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { decrire, etatJour, symbole, type Occupation } from '../../../utils/disponibilites'
import { CalendrierDisponibilites } from '../CalendrierDisponibilites'

const occupations: Occupation[] = [
  { debut: '2027-01-08', fin: '2027-01-10', etat: 'RESERVE' },
  { debut: '2027-01-10', fin: '2027-01-12', etat: 'ATTENTE' },
  { debut: '2027-01-15', fin: '2027-01-15', etat: 'ATTENTE' },
  { debut: '2027-01-23', fin: '2027-01-24', etat: 'INDISPONIBLE' },
]

describe('état d’un jour', () => {
  it.each([
    ['2027-01-07', 'LIBRE', 'libre'],
    ['2027-01-08', 'ARRIVEE', 'libre le matin, arrivée d’un groupe'],
    ['2027-01-09', 'RESERVE', 'réservé'],
    // Départ et arrivée le même jour : la journée est prise
    ['2027-01-10', 'RESERVE', 'réservé'],
    ['2027-01-12', 'DEPART', 'départ d’un groupe en attente, libre à partir de midi'],
    ['2027-01-15', 'JOURNEE', 'en attente pour la journée'],
    ['2027-01-23', 'INDISPONIBLE', 'indisponible'],
  ])('%s : %s', (jour, type, description) => {
    const etat = etatJour(jour, occupations)
    expect(etat.type).toBe(type)
    expect(decrire(etat)).toBe(description)
    expect(symbole(etat) === '').toBe(type === 'LIBRE')
  })
})

describe('calendrier public', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'], now: new Date('2027-01-02T10:00:00') })
    server.use(http.get('*/disponibilites', () => HttpResponse.json(occupations)))
  })
  afterEach(() => { vi.useRealTimers() })

  it('affiche deux mois et dit l’état de chaque date', async () => {
    render(<CalendrierDisponibilites apiBase="/wp-json/locagest/v1/" />)

    const [janvier] = await screen.findAllByRole('table')
    expect(within(janvier!).getByText('9 janvier : réservé')).toBeInTheDocument()
    expect(within(janvier!).getByText('1 janvier : passé')).toBeInTheDocument()
    expect(screen.getByRole('table', { name: 'Février 2027' })).toBeInTheDocument()
  })

  it('avance de mois en mois, sans revenir avant le mois courant', async () => {
    render(<CalendrierDisponibilites apiBase="/wp-json/locagest/v1" />)
    const precedent = await screen.findByRole('button', { name: /mois précédent/i })
    expect(precedent).toBeDisabled()

    await userEvent.click(screen.getByRole('button', { name: /mois suivant/i }))

    expect(screen.getByRole('table', { name: 'Mars 2027' })).toBeInTheDocument()
    expect(precedent).toBeEnabled()

    await userEvent.click(precedent)
    expect(screen.getByRole('button', { name: /mois suivant/i })).toHaveFocus()
  })

  it('signale que le calendrier est indisponible plutôt que de tout montrer libre', async () => {
    server.use(http.get('*/disponibilites', () => new HttpResponse(null, { status: 500 })))
    render(<CalendrierDisponibilites apiBase="/wp-json/locagest/v1" />)

    expect(await screen.findByRole('alert')).toHaveTextContent('ne peut pas être affiché')
    expect(screen.queryByRole('table')).not.toBeInTheDocument()
  })
})
