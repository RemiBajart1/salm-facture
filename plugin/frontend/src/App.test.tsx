import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { App } from './App'
import { AuthProvider } from './contexts/AuthContext'

vi.mock('./pages/GardienPage', () => ({ GardienPage: () => <p>écran gardien</p> }))
vi.mock('./components/tresorier/Dashboard', () => ({ Dashboard: () => <p>écran trésorier</p> }))
vi.mock('./components/responsable/NouveauSejour', () => ({ NouveauSejour: () => <p>écran responsable</p> }))

function ouvrir(roles: string[], chemin = '/') {
  window.locagestConfig = { apiBase: '/wp-json/locagest/v1', token: 'jeton', roles }
  render(
    <MemoryRouter initialEntries={[chemin]}>
      <AuthProvider>
        <App />
      </AuthProvider>
    </MemoryRouter>,
  )
}

describe('App : rôles cumulés', () => {
  afterEach(() => {
    delete window.locagestConfig
  })

  it('permet à un trésorier aussi gardien de passer d\'un écran à l\'autre', async () => {
    ouvrir(['locagest_gardien', 'locagest_tresorier'])

    expect(screen.getByText('écran trésorier')).toBeInTheDocument()
    await userEvent.click(screen.getByRole('link', { name: 'Mes séjours' }))
    expect(screen.getByText('écran gardien')).toBeInTheDocument()
  })

  it('ignore les rôles WordPress standards', () => {
    ouvrir(['administrator', 'locagest_resp_location'])

    expect(screen.getByText('écran responsable')).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Tableau de bord' })).not.toBeInTheDocument()
  })

  it('n\'affiche aucun écran sans rôle LocaGest (WordPress affiche le message)', () => {
    ouvrir(['administrator'])

    expect(screen.queryByText(/écran/)).not.toBeInTheDocument()
  })

  it('renvoie vers un écran autorisé, sans menu quand il n’y en a qu’un', () => {
    ouvrir(['locagest_gardien'], '/tableau-de-bord')

    expect(screen.getByText('écran gardien')).toBeInTheDocument()
    expect(screen.queryByRole('navigation')).not.toBeInTheDocument()
  })
})
