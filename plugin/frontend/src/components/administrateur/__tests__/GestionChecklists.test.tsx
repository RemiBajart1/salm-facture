import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { delay, http, HttpResponse } from 'msw'
import { describe, expect, it } from 'vitest'
import { server } from '../../../test/server'
import { GestionChecklists } from '../GestionChecklists'

const BASE = '/wp-json/locagest/v1'

describe('GestionChecklists', () => {
  it("enregistre l'aide sans annuler un changement de type encore en cours", async () => {
    const recus: unknown[] = []
    server.use(
      http.get(`${BASE}/admin/checklists`, () => HttpResponse.json([
        { id: 1, nom: 'Ouverture', items: [{ id: 5, libelle: 'Poubelles', type: 'CASE', aide: '' }] },
      ])),
      http.put(`${BASE}/admin/checklists/items/5`, async ({ request }) => {
        const corps = await request.json()
        // Le premier envoi est lent : le second ne doit pas le doubler.
        if (recus.length === 0) { recus.push(corps); await delay(100) } else recus.push(corps)
        return HttpResponse.json({ ok: true })
      }),
    )
    render(<GestionChecklists />)

    await userEvent.selectOptions(await screen.findByRole('combobox', { name: 'Type de Poubelles' }), 'POUBELLES')
    await userEvent.type(screen.getByRole('textbox', { name: 'Aide de Poubelles' }), 'Bacs jaunes')
    await userEvent.tab()

    await waitFor(() => expect(recus).toEqual([
      { libelle: 'Poubelles', type: 'POUBELLES', aide: '' },
      { libelle: 'Poubelles', type: 'POUBELLES', aide: 'Bacs jaunes' },
    ]))
  })

  it("revient au type enregistré si l'envoi échoue", async () => {
    server.use(
      http.get(`${BASE}/admin/checklists`, () => HttpResponse.json([
        { id: 1, nom: 'Ouverture', items: [{ id: 5, libelle: 'Poubelles', type: 'CASE', aide: '' }] },
      ])),
      http.put(`${BASE}/admin/checklists/items/5`, () => HttpResponse.json({}, { status: 500 })),
    )
    render(<GestionChecklists />)
    const type = await screen.findByRole('combobox', { name: 'Type de Poubelles' })

    await userEvent.selectOptions(type, 'POUBELLES')

    expect(await screen.findByRole('alert')).toHaveTextContent("n'a pas été enregistrée")
    await waitFor(() => expect(type).toHaveValue('CASE'))
  })
})
