import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { AccueilGardien } from '../AccueilGardien'

const jour = (decalage: number) => new Date(Date.now() + decalage * 86400000).toISOString().slice(0, 10)

describe('AccueilGardien', () => {
  it('propose le compte-rendu du dernier séjour terminé', async () => {
    server.use(http.get('/wp-json/locagest/v1/sejours', ({ request }) => {
      const passes = new URL(request.url).searchParams.get('actif') ? [] : [
        { id: 7, statut: 'TERMINE', date_debut: jour(-5), date_fin: jour(-3), categories: [] },
      ]
      return HttpResponse.json({ items: passes, total: passes.length, page: 0, size: 100 })
    }))
    const choisir = vi.fn()
    render(<AccueilGardien onSelectSejour={vi.fn()} onSelectChecklist={vi.fn()} onSelectCompteRendu={choisir} onOuvrirTravaux={vi.fn()} />)

    await userEvent.click(await screen.findByRole('button', { name: /Compte-rendu du dernier séjour/ }))

    expect(choisir).toHaveBeenCalledWith('7')
  })
})
