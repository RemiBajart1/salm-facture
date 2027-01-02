import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it } from 'vitest'
import { server } from '../../../test/server'
import { ConfigHelloAsso } from '../ConfigHelloAsso'

const URL = '*/admin/helloasso'
const CONFIG = { organisation: 'ucjg-salm', client_id: 'abc', secret_defini: true, bac_a_sable: false }

describe('ConfigHelloAsso', () => {
  it('enregistre sans ressaisir le secret, et affiche le refus de HelloAsso', async () => {
    const recus: unknown[] = []
    server.use(
      http.get(URL, () => HttpResponse.json(CONFIG)),
      http.put(URL, async ({ request }) => {
        recus.push(await request.json())
        return recus.length === 1
          ? HttpResponse.json(CONFIG)
          : HttpResponse.json({ message: 'HelloAsso refuse ces identifiants.' }, { status: 400 })
      }),
    )
    render(<ConfigHelloAsso />)
    const bouton = await screen.findByRole('button', { name: 'Enregistrer HelloAsso' })
    expect(screen.getByLabelText(/Client secret/)).not.toBeRequired()

    await userEvent.click(bouton)
    expect(await screen.findByText('Configuration HelloAsso enregistrée.')).toBeInTheDocument()
    expect(recus[0]).toEqual({ organisation: 'ucjg-salm', client_id: 'abc', client_secret: '' })

    await userEvent.type(screen.getByLabelText(/Client ID/), 'd')
    expect(screen.getByLabelText(/Client secret/)).toBeRequired()
    await userEvent.type(screen.getByLabelText(/Client secret/), 'mauvais')
    await userEvent.click(bouton)
    expect(await screen.findByRole('alert')).toHaveTextContent('HelloAsso refuse ces identifiants.')
    expect(screen.getByLabelText(/Client secret/)).toHaveAttribute('aria-invalid', 'true')
    expect(screen.getByLabelText(/Client ID/)).toHaveAccessibleDescription(/HelloAsso refuse/)

    await userEvent.type(screen.getByLabelText(/Identifiant de l'association/), ' Salm')
    await userEvent.click(bouton)
    expect(screen.getByLabelText(/Identifiant de l'association/)).toHaveAttribute('aria-invalid', 'true')
    expect(recus).toHaveLength(2)
  })
})
