import { render, screen } from '@testing-library/react'
import axe from 'axe-core'
import { MemoryRouter } from 'react-router'
import { describe, expect, it, vi } from 'vitest'
import { LienNouveautes } from '../components/common/LienNouveautes'
import { NouveautesPage } from './NouveautesPage'

vi.mock('../data/versions', () => ({
  VERSIONS: [
    { version: '1.1.0', date: '2027-02-01', lignes: ['Un écran de plus.'] },
    { version: '1.0.0', date: '2027-01-03', lignes: ['Première version.'] },
  ],
}))

describe('notes de version', () => {
  it('annonce la version installée dans le lien', () => {
    render(<LienNouveautes />, { wrapper: MemoryRouter })

    expect(screen.getByRole('link', { name: 'Nouveautés (version 1.1.0)' })).toHaveAttribute('href', '/nouveautes')
  })

  it('liste les versions avec leur lien vers GitHub', () => {
    render(<NouveautesPage />, { wrapper: MemoryRouter })

    expect(screen.getAllByRole('heading', { level: 2 }).map((t) => t.textContent))
      .toEqual(['Version 1.1.0', 'Version 1.0.0'])
    expect(screen.getByText('1 février 2027')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: /de la version 1\.1\.0/ }).getAttribute('href')).toMatch(/\/releases$/)
    expect(screen.getByRole('link', { name: /de la version 1\.0\.0/ }).getAttribute('href'))
      .toMatch(/\/releases\/tag\/v1\.0\.0$/)
  })

  it('respecte les règles axe', async () => {
    render(<NouveautesPage />, { wrapper: MemoryRouter })

    const { violations } = await axe.run(document.body, { rules: { 'color-contrast': { enabled: false } } })
    expect(violations).toEqual([])
  })
})
