import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { ConfirmationDates } from '../ConfirmationDates'

const sejour = (debut: string, fin: string) =>
  server.use(http.get('/wp-json/locagest/v1/sejours/1', () =>
    HttpResponse.json({ id: 1, statut: 'PLANIFIE', date_debut: debut, date_fin: fin, categories: [] })))

const afficher = (confirme = false, onConfirmer = vi.fn()) =>
  render(
    <ConfirmationDates sejourId="1" confirme={confirme} onConfirmer={onConfirmer} onRetour={() => {}}>
      <p>Saisie</p>
    </ConfirmationDates>,
  )

describe('ConfirmationDates', () => {
  it.each([['2000-01-01', '2000-01-03', 'passé'], ['2099-01-01', '2099-01-03', 'futur']])(
    'demande confirmation hors des dates (%s)', async (debut, fin, mot) => {
      sejour(debut, fin)
      const onConfirmer = vi.fn()
      afficher(false, onConfirmer)

      expect(await screen.findByRole('alert')).toHaveTextContent(`séjour ${mot}`)
      expect(screen.queryByText('Saisie')).not.toBeInTheDocument()
      await userEvent.click(screen.getByRole('button', { name: /Oui/ }))
      expect(onConfirmer).toHaveBeenCalled()
    })

  it("n'avertit pas pendant le séjour", async () => {
    sejour('2000-01-01', '2099-01-03')
    afficher()

    expect(await screen.findByText('Saisie')).toBeInTheDocument()
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })
})
