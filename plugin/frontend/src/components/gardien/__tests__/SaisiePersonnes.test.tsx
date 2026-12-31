import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { describe, expect, it, vi } from 'vitest'
import { server } from '../../../test/server'
import { SaisiePersonnes } from '../SaisiePersonnes'

const BASE = '/wp-json/locagest/v1'

const sejour = {
  id: 1, statut: 'EN_COURS', date_debut: '2027-01-02', date_fin: '2027-01-04', nb_nuits: 2,
  min_personnes_total: 40, tarif_forfait_categorie_id: 1,
  categories: [
    { id: 10, tarif_personne_id: 1, nom_snapshot: 'Extérieur', prix_nuit_snapshot: 18, nb_previsionnel: 35 },
    { id: 11, tarif_personne_id: 4, nom_snapshot: 'Présence journée sans nuitée (par jour)', prix_nuit_snapshot: 8, nb_previsionnel: 0 },
  ],
}

function afficher(onPatch: (body: unknown) => void = () => {}, donnees: object = sejour) {
  server.use(
    http.get(`${BASE}/sejours/1`, () => HttpResponse.json(donnees)),
    http.get(`${BASE}/sejours/1/facture`, () => new HttpResponse(null, { status: 404 })),
    http.patch(`${BASE}/sejours/1/personnes`, async ({ request }) => {
      onPatch(await request.json())
      return new HttpResponse(null, { status: 204 })
    }),
  )
  const onNavigate = vi.fn()
  render(<SaisiePersonnes sejourId="1" onNavigate={onNavigate} />)
  return onNavigate
}

const champ = async (nuit: number, nom: string) => {
  const nuits = await screen.findAllByRole('region', { name: /Nuit du/ }, { timeout: 5000 })
  return within(within(nuits[nuit]).getByRole('group', { name: nom })).getByRole('spinbutton')
}

const saisir = async (element: HTMLElement, valeur: string) => {
  await userEvent.clear(element)
  await userEvent.type(element, valeur)
}

describe('SaisiePersonnes', () => {
  it('saisit chaque nuit et calcule le forfait nuit par nuit', async () => {
    let recu: unknown
    const onNavigate = afficher((body) => { recu = body })

    await saisir(await champ(1, 'Nombre de Extérieur'), '47')

    expect(screen.getByTestId('montant-nuit-1')).toHaveTextContent('720')
    expect(screen.getByTestId('montant-nuit-2')).toHaveTextContent('846')
    expect(screen.getByText('Taxe séjour adultes (82 × 0,88 €)')).toBeInTheDocument()

    await userEvent.click(screen.getByRole('button', { name: /Suivant/ }))

    await waitFor(() => expect(onNavigate).toHaveBeenCalledWith('supplements'))
    expect(recu).toMatchObject({
      nuits: [
        { date: '2027-01-02', nb_adultes: 35, nb_enfants: 0, categories: [{ id: 10, nb: 35 }] },
        { date: '2027-01-03', nb_adultes: 47, nb_enfants: 0, categories: [{ id: 10, nb: 47 }] },
      ],
      journees: [{ date: '2027-01-02' }, { date: '2027-01-03' }, { date: '2027-01-04' }],
    })
  })

  it('bloque la suite si adultes + enfants ne correspond pas au total', async () => {
    afficher()

    await saisir(await champ(0, "Nombre d'adultes"), '10')

    expect(screen.getByRole('alert')).toHaveTextContent('35 personnes')
    expect(screen.getByRole('button', { name: /Suivant/ })).toBeDisabled()
  })

  it('applique le minimum du séjour à une journée sans nuitée', async () => {
    let recu: unknown
    afficher((body) => { recu = body }, {
      ...sejour, date_fin: '2027-01-02', nb_nuits: 0, min_personnes_total: 15,
      categories: [{ ...sejour.categories[1], nb_previsionnel: 10 }],
    })

    expect(await screen.findByTestId('montant-journee')).toHaveTextContent('120')

    await userEvent.click(screen.getByRole('button', { name: /Suivant/ }))

    await waitFor(() => expect(recu).toMatchObject({
      nuits: [], journees: [{ date: '2027-01-02', categories: [{ id: 11, nb: 10 }] }],
    }))
  })

  it('recopie la nuit précédente', async () => {
    afficher()
    await saisir(await champ(0, "Nombre d'enfants"), '5')

    await userEvent.click(screen.getByRole('button', { name: 'Recopier la nuit précédente' }))

    expect(await champ(1, "Nombre d'enfants")).toHaveValue(5)
    expect(await champ(1, "Nombre d'adultes")).toHaveValue(30)
  })
})
