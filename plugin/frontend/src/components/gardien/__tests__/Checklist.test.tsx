import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it } from 'vitest'
import { server } from '../../../test/server'
import { Checklist } from '../Checklist'

const BASE = '/wp-json/locagest/v1'

function reponse(modifiable: boolean) {
  return http.get(`${BASE}/sejours/1/checklists`, () => HttpResponse.json({
    modifiable,
    checklists: [{ id: 1, nom: 'Ouverture', items: [{ id: 5, libelle: 'Ouvrir le portail', type: 'CASE', valeur: '' }] }],
  }))
}

describe('Checklist', () => {
  it('enregistre la case cochée', async () => {
    let recu: unknown
    server.use(reponse(true), http.put(`${BASE}/sejours/1/checklists/items/5`, async ({ request }) => {
      recu = await request.json()
      return HttpResponse.json({ ok: true })
    }))
    render(<Checklist sejourId="1" />)

    await userEvent.click(await screen.findByRole('checkbox', { name: 'Ouvrir le portail' }))

    await waitFor(() => expect(recu).toEqual({ valeur: '1' }))
    expect(screen.getByText('Ouverture (1/1)')).toBeInTheDocument()
  })

  it("décoche la case et le signale si l'enregistrement échoue", async () => {
    server.use(reponse(true), http.put(`${BASE}/sejours/1/checklists/items/5`, () => new HttpResponse(null, { status: 500 })))
    render(<Checklist sejourId="1" />)
    const caseACocher = await screen.findByRole('checkbox', { name: 'Ouvrir le portail' })

    await userEvent.click(caseACocher)

    expect(await screen.findByRole('alert')).toHaveTextContent('Non enregistré')
    expect(caseACocher).not.toBeChecked()
  })

  it('est en lecture seule hors du séjour', async () => {
    server.use(reponse(false))
    render(<Checklist sejourId="1" />)

    expect(await screen.findByRole('checkbox', { name: 'Ouvrir le portail' })).toBeDisabled()
  })
})
