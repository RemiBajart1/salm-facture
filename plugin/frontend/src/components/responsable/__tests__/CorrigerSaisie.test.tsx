import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { CorrigerSaisie } from '../CorrigerSaisie'

describe('CorrigerSaisie', () => {
  it('peut être fermée sans terminer la correction', async () => {
    const onClose = vi.fn()
    render(<CorrigerSaisie sejourId="1" onClose={onClose} />)

    await userEvent.click(screen.getByRole('button', { name: 'Fermer la correction' }))

    expect(onClose).toHaveBeenCalled()
  })
})
