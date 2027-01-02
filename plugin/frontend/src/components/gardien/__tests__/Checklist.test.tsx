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
    liable: modifiable,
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

  it('signale une intervention liée au séjour', async () => {
    let recu: unknown
    server.use(
      reponse(true),
      http.get(`${BASE}/pieces`, () => HttpResponse.json([{ id: '1', nom: 'Rez-de-chaussée', pieces: [{ id: '3', nom: 'Bureau' }] }])),
      http.post(`${BASE}/travaux`, async ({ request }) => {
        recu = await request.json()
        return HttpResponse.json({ id: '9' })
      }),
    )
    render(<Checklist sejourId="1" />)
    const bouton = await screen.findByRole('button', { name: 'Signaler une intervention nécessaire' })

    await userEvent.click(bouton)
    await userEvent.type(screen.getByLabelText('Titre'), 'Fuite')
    await userEvent.click(screen.getByLabelText('Pièce'))
    await userEvent.click(await screen.findByRole('button', { name: /^Bureau/ }))
    await userEvent.type(screen.getByLabelText('Description du problème'), 'Robinet')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    expect(await screen.findByText(/Signalement envoyé/)).toBeInTheDocument()
    expect(recu).toMatchObject({ titre: 'Fuite', piece_id: 3, sejour_id: 1 })
    expect(bouton).toHaveFocus()
  })

  it('ne lie pas le séjour non modifiable et rend le focus après annulation', async () => {
    localStorage.clear()
    let recu: unknown
    server.use(
      reponse(false),
      http.get(`${BASE}/pieces`, () => HttpResponse.json([{ id: '1', nom: 'Rez-de-chaussée', pieces: [{ id: '3', nom: 'Bureau' }] }])),
      http.post(`${BASE}/travaux`, async ({ request }) => {
        recu = await request.json()
        return HttpResponse.json({ id: '9' })
      }),
    )
    render(<Checklist sejourId="1" />)
    const bouton = await screen.findByRole('button', { name: 'Signaler une intervention nécessaire' })

    await userEvent.click(bouton)
    await userEvent.click(screen.getByRole('button', { name: 'Annuler' }))
    expect(bouton).toHaveFocus()

    await userEvent.click(bouton)
    await userEvent.type(screen.getByLabelText('Titre'), 'Fuite')
    await userEvent.click(screen.getByLabelText('Pièce'))
    await userEvent.click(await screen.findByRole('button', { name: /^Bureau/ }))
    await userEvent.type(screen.getByLabelText('Description du problème'), 'Robinet')
    await userEvent.click(screen.getByRole('button', { name: 'Enregistrer' }))

    await waitFor(() => expect(recu).toMatchObject({ sejour_id: null }))
  })

  it('est en lecture seule hors du séjour', async () => {
    server.use(reponse(false))
    render(<Checklist sejourId="1" />)

    expect(await screen.findByRole('checkbox', { name: 'Ouvrir le portail' })).toBeDisabled()
  })

  it('relève la cuve à fioul par pas de 100 litres', async () => {
    const recus: unknown[] = []
    server.use(
      http.get(`${BASE}/sejours/1/checklists`, () => HttpResponse.json({
        modifiable: true,
        checklists: [{ id: 1, nom: 'Ouverture', items: [{ id: 5, libelle: 'Cuve', type: 'LITRES', valeur: '1200' }] }],
      })),
      http.put(`${BASE}/sejours/1/checklists/items/5`, async ({ request }) => {
        recus.push(await request.json())
        return HttpResponse.json({ ok: true })
      }),
    )
    render(<Checklist sejourId="1" />)

    await userEvent.click(await screen.findByRole('button', { name: 'Ajouter 100 litres : Cuve' }))
    await userEvent.click(screen.getByRole('button', { name: 'Retirer 100 litres : Cuve' }))
    const champ = screen.getByRole('textbox')
    await userEvent.clear(champ)
    await userEvent.type(champ, '40001')
    await userEvent.tab()

    await waitFor(() => expect(recus).toEqual([{ valeur: '1300' }, { valeur: '1200' }]))
    expect(screen.getByRole('alert')).toHaveTextContent('entre 0 et 40 000')
    expect(champ).toHaveAccessibleDescription(/entre 0 et 40 000/)
    expect(champ).toBeInvalid()

    // Le multiple de 100 n'est qu'une aide : 1250 est accepté tel quel
    await userEvent.clear(champ)
    await userEvent.type(champ, '1250')
    await userEvent.tab()
    await waitFor(() => expect(recus[recus.length - 1]).toEqual({ valeur: '1250' }))
  })

  it('ne permet pas de retirer des litres quand rien n’est relevé', async () => {
    server.use(http.get(`${BASE}/sejours/1/checklists`, () => HttpResponse.json({
      modifiable: true,
      checklists: [{ id: 1, nom: 'Ouverture', items: [{ id: 5, libelle: 'Cuve', type: 'LITRES', valeur: '' }] }],
    })))
    render(<Checklist sejourId="1" />)

    expect(await screen.findByRole('button', { name: 'Retirer 100 litres : Cuve' })).toBeDisabled()
  })

  it('borne les boutons à 40 000 litres', async () => {
    const recus: unknown[] = []
    server.use(
      http.get(`${BASE}/sejours/1/checklists`, () => HttpResponse.json({
        modifiable: true,
        checklists: [{ id: 1, nom: 'Ouverture', items: [{ id: 5, libelle: 'Cuve', type: 'LITRES', valeur: '39950' }] }],
      })),
      http.put(`${BASE}/sejours/1/checklists/items/5`, async ({ request }) => {
        recus.push(await request.json())
        return HttpResponse.json({ ok: true })
      }),
    )
    render(<Checklist sejourId="1" />)

    await userEvent.click(await screen.findByRole('button', { name: 'Ajouter 100 litres : Cuve' }))

    await waitFor(() => expect(recus).toEqual([{ valeur: '40000' }]))
    expect(screen.getByRole('button', { name: 'Ajouter 100 litres : Cuve' })).toBeDisabled()
  })

  it('revient au dernier relevé enregistré si l’envoi échoue', async () => {
    server.use(
      http.get(`${BASE}/sejours/1/checklists`, () => HttpResponse.json({
        modifiable: true,
        checklists: [{ id: 1, nom: 'Ouverture', items: [{ id: 5, libelle: 'Cuve', type: 'LITRES', valeur: '1200' }] }],
      })),
      http.put(`${BASE}/sejours/1/checklists/items/5`, () => HttpResponse.json({}, { status: 500 })),
    )
    render(<Checklist sejourId="1" />)

    await userEvent.click(await screen.findByRole('button', { name: 'Ajouter 100 litres : Cuve' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('Non enregistré')
    expect(screen.getByRole('textbox')).toHaveValue('1200')
  })
})
