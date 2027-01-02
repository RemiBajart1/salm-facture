import { act, renderHook, waitFor } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import { useEtatHistorique } from './useEtatHistorique'

const volets = () => renderHook(() => ({
  planning: useEtatHistorique('planning', false, { independant: true }),
  horaires: useEtatHistorique('horaires', false, { independant: true }),
}))

describe('useEtatHistorique, volets indépendants', () => {
  it('ferme un volet sans refermer celui ouvert après lui', () => {
    const { result } = volets()
    act(() => result.current.planning[1](true))
    act(() => result.current.horaires[1](true))

    act(() => result.current.planning[1](false))

    expect(result.current.planning[0]).toBe(false)
    expect(result.current.horaires[0]).toBe(true)
  })

  it('recule quand rien d’autre n’a changé', async () => {
    const { result } = volets()
    act(() => result.current.planning[1](true))
    const rang = window.history.state.locagest.rang

    act(() => result.current.planning[1](false))

    await waitFor(() => expect(result.current.planning[0]).toBe(false))
    expect(window.history.state?.locagest?.rang ?? 0).toBe(rang - 1)
  })
})
