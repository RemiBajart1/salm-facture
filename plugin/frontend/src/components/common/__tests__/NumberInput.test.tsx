import { useState } from 'react'
import { describe, it, expect, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { NumberInput } from '../NumberInput'

describe('NumberInput', () => {
  it('affiche la valeur initiale', () => {
    render(<NumberInput libelle="Effectif" value={5} onChange={() => {}} />)
    expect(screen.getByRole('textbox')).toHaveValue('5')
  })

  it('accepte la saisie clavier', async () => {
    const onChange = vi.fn()
    render(<NumberInput libelle="Effectif" value={3} onChange={onChange} />)
    const input = screen.getByRole('textbox')
    await userEvent.clear(input)
    await userEvent.type(input, '8')
    expect(onChange).toHaveBeenLastCalledWith(8)
  })

  it('appelle onChange avec valeur - 1 au clic sur −', async () => {
    const onChange = vi.fn()
    render(<NumberInput libelle="Effectif" value={5} onChange={onChange} />)
    await userEvent.click(screen.getByRole('button', { name: /Diminuer/ }))
    expect(onChange).toHaveBeenCalledWith(4)
  })

  it('appelle onChange avec valeur + 1 au clic sur +', async () => {
    const onChange = vi.fn()
    render(<NumberInput libelle="Effectif" value={5} onChange={onChange} />)
    await userEvent.click(screen.getByRole('button', { name: /Augmenter/ }))
    expect(onChange).toHaveBeenCalledWith(6)
  })

  it('désactive − quand valeur = min', () => {
    render(<NumberInput libelle="Effectif" value={0} onChange={() => {}} min={0} />)
    expect(screen.getByRole('button', { name: /Diminuer/ })).toBeDisabled()
  })

  it('désactive + quand valeur = max', () => {
    render(<NumberInput libelle="Effectif" value={10} onChange={() => {}} max={10} />)
    expect(screen.getByRole('button', { name: /Augmenter/ })).toBeDisabled()
  })

  it('ne passe pas en dessous du min', async () => {
    const onChange = vi.fn()
    render(<NumberInput libelle="Effectif" value={0} onChange={onChange} min={0} />)
    await userEvent.click(screen.getByRole('button', { name: /Diminuer/ }))
    expect(onChange).not.toHaveBeenCalled()
  })

  it('ne dépasse pas le max', async () => {
    const onChange = vi.fn()
    render(<NumberInput libelle="Effectif" value={5} onChange={onChange} max={5} />)
    await userEvent.click(screen.getByRole('button', { name: /Augmenter/ }))
    expect(onChange).not.toHaveBeenCalled()
  })

  it('est désactivé quand disabled=true', () => {
    render(<NumberInput libelle="Effectif" value={5} onChange={() => {}} disabled />)
    expect(screen.getByRole('button', { name: /Diminuer/ })).toBeDisabled()
    expect(screen.getByRole('button', { name: /Augmenter/ })).toBeDisabled()
  })

  it('nomme le champ avec le libellé', () => {
    render(<NumberInput libelle="Nombre d'adultes" value={5} onChange={() => {}} />)
    expect(screen.getByRole('textbox', { name: "Nombre d'adultes" })).toBeInTheDocument()
  })

  it('signale un champ quitté vide au lieu de revenir au minimum', () => {
    const onChange = vi.fn()
    const onVide = vi.fn()
    render(<NumberInput libelle="Effectif" value={30} min={1} onChange={onChange} onVide={onVide} />)
    const champ = screen.getByRole('textbox')
    fireEvent.change(champ, { target: { value: '' } })
    fireEvent.blur(champ)
    expect(onVide).toHaveBeenCalled()
    expect(onChange).not.toHaveBeenCalled()
    expect(champ).toHaveValue('30')
  })

  it('ignore le signe moins et les lettres, et le dit', async () => {
    const onChange = vi.fn()
    render(<NumberInput libelle="Effectif" value={0} onChange={onChange} />)
    const champ = screen.getByRole('textbox')
    await userEvent.clear(champ)
    await userEvent.type(champ, '-a5')
    expect(champ).toHaveValue('5')
    expect(onChange).toHaveBeenLastCalledWith(5)
    expect(screen.getByRole('alert')).toBeInTheDocument()
    expect(champ).toHaveAttribute('aria-invalid', 'true')
  })

  it('garde l’avertissement quand « 05 » est réécrit « 5 »', async () => {
    function Champ() {
      const [valeur, setValeur] = useState(0)
      return <NumberInput libelle="Effectif" value={valeur} onChange={setValeur} />
    }
    render(<Champ />)
    const champ = screen.getByRole('textbox')
    await userEvent.type(champ, ',5')
    expect(champ).toHaveValue('5')
    expect(screen.getByRole('alert')).toHaveTextContent('virgule')
  })

  it('signale une valeur ramenée au maximum', () => {
    render(<NumberInput libelle="Effectif" value={5} max={10} onChange={() => {}} />)
    const champ = screen.getByRole('textbox')
    fireEvent.change(champ, { target: { value: '50' } })
    fireEvent.blur(champ)
    expect(screen.getByRole('alert')).toHaveTextContent('Maximum : 10.')
  })

  it('accepte les flèches haut et bas du clavier', () => {
    const onChange = vi.fn()
    render(<NumberInput libelle="Effectif" value={5} onChange={onChange} />)
    fireEvent.keyDown(screen.getByRole('textbox'), { key: 'ArrowUp' })
    expect(onChange).toHaveBeenCalledWith(6)
  })
})
