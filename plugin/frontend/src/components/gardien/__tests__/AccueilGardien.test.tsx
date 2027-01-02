import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { AccueilGardien } from '../AccueilGardien'

const jour = (decalage: number) => new Date(Date.now() + decalage * 86400000).toISOString().slice(0, 10)

const sejour = (id: number, champs: object) => ({
  id, statut: 'PLANIFIE', date_debut: '2099-03-05', date_fin: '2099-03-07', nb_nuits: 2,
  categories: [{ id: 1, nom_snapshot: 'Adulte', prix_nuit_snapshot: 18, nb_previsionnel: 30 }], ...champs,
})

describe('AccueilGardien', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('propose le compte-rendu du dernier séjour terminé', async () => {
    server.use(http.get('/wp-json/locagest/v1/sejours', ({ request }) => {
      const passes = new URL(request.url).searchParams.get('actif') ? [] : [
        { id: 7, statut: 'TERMINE', date_debut: jour(-5), date_fin: jour(-3), categories: [] },
      ]
      return HttpResponse.json({ items: passes, total: passes.length, page: 0, size: 100 })
    }))
    const choisir = vi.fn()
    render(<AccueilGardien onSelectSejour={vi.fn()} onSelectChecklist={vi.fn()} onSelectCompteRendu={choisir} onOuvrirTravaux={vi.fn()} onSelectReservation={vi.fn()} />)

    await userEvent.click(await screen.findByRole('button', { name: /Compte-rendu du dernier séjour/ }))

    expect(choisir).toHaveBeenCalledWith('7')
  })

  it('masque les séjours annulés et propose la facture établie', async () => {
    server.use(http.get('/wp-json/locagest/v1/sejours', () => HttpResponse.json({
      items: [
        sejour(1, { nom_groupe: 'Scouts', facture_active: 'FAC-2099-001', facture_statut: 'PAYEE' }),
        sejour(2, { nom_groupe: 'Chorale', statut: 'ANNULE' }),
      ],
      total: 2, page: 0, size: 100,
    })))
    render(<AccueilGardien onSelectSejour={() => {}} onSelectChecklist={() => {}} onSelectCompteRendu={() => {}} onOuvrirTravaux={() => {}} onSelectReservation={() => {}} />)

    expect(await screen.findByText('Scouts')).toBeInTheDocument()
    expect(screen.queryByText('Chorale')).not.toBeInTheDocument()
    expect(screen.getByText('Réglé')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Facture FAC-2099-001/ })).toBeInTheDocument()
  })

  it('affiche le groupe et le responsable, sans badge « À venir »', async () => {
    server.use(http.get('/wp-json/locagest/v1/sejours', () => HttpResponse.json({
      items: [sejour(1, { nom_groupe: 'Scouts', nom_locataire: 'Dupont Camille' })], total: 1, page: 0, size: 100,
    })))
    render(<AccueilGardien onSelectSejour={() => {}} onSelectChecklist={() => {}} onSelectCompteRendu={() => {}} onOuvrirTravaux={() => {}} onSelectReservation={() => {}} />)

    expect(await screen.findByRole('button', { name: /Scouts\s*— Dupont Camille/ })).toBeInTheDocument()
    expect(screen.queryByText('À venir')).not.toBeInTheDocument()
  })

  it('regroupe les actions sous un menu sur mobile', async () => {
    vi.stubGlobal('matchMedia', () => ({ matches: true, addEventListener: () => {}, removeEventListener: () => {} }))
    server.use(http.get('/wp-json/locagest/v1/sejours', () => HttpResponse.json({
      items: [sejour(1, { nom_groupe: 'Scouts' })], total: 1, page: 0, size: 100,
    })))
    const checklist = vi.fn()
    render(<AccueilGardien onSelectSejour={() => {}} onSelectChecklist={checklist} onSelectCompteRendu={() => {}} onOuvrirTravaux={() => {}} onSelectReservation={() => {}} />)

    const menu = await screen.findByText('Actions')
    expect(screen.getByText(/Bon de réservation/)).not.toBeVisible()
    await userEvent.click(menu)
    await userEvent.click(screen.getByRole('button', { name: /Checklist/ }))

    expect(checklist).toHaveBeenCalledWith('1')
  })
})
