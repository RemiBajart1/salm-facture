import { useState } from 'react'
import styles from './NumberInput.module.css'

interface NumberInputProps {
  value: number
  onChange: (value: number) => void
  min?: number
  max?: number
  disabled?: boolean
  'aria-label'?: string
  /** Libellé du champ de saisie, quand le groupe n'en porte pas */
  inputLabel?: string
  /** Complète « Diminuer » / « Augmenter » pour distinguer les boutons */
  suffixeBoutons?: string
  /** Champ quitté vide : à défaut, la valeur revient au minimum */
  onVide?: () => void
}

export function NumberInput({
  value,
  onChange,
  min = 0,
  max = 999,
  disabled = false,
  'aria-label': ariaLabel,
  inputLabel,
  suffixeBoutons,
  onVide,
}: NumberInputProps) {
  const [inputValue, setInputValue] = useState(String(value))

  // Resynchronisation pendant le rendu : un effet différé pourrait écraser une saisie en cours
  const [valeurAffichee, setValeurAffichee] = useState(value)
  if (value !== valeurAffichee) {
    setValeurAffichee(value)
    setInputValue(String(value))
  }

  const suffixe = suffixeBoutons ? ` ${suffixeBoutons}` : ''

  const handleDecrement = () => {
    if (value > min) onChange(value - 1)
  }

  const handleIncrement = () => {
    if (value < max) onChange(value + 1)
  }

  const handleChange = (e: React.ChangeEvent<HTMLInputElement>) => {
    const raw = e.target.value
    setInputValue(raw)
    const parsed = parseInt(raw, 10)
    if (!isNaN(parsed) && parsed >= min && parsed <= max) {
      onChange(parsed)
    }
  }

  const handleBlur = () => {
    const parsed = parseInt(inputValue, 10)
    if (isNaN(parsed) && onVide) {
      setInputValue(String(value))
      onVide()
    } else if (isNaN(parsed) || parsed < min) {
      setInputValue(String(min))
      onChange(min)
    } else if (parsed > max) {
      setInputValue(String(max))
      onChange(max)
    }
  }

  return (
    <div className={styles.container} role="group" aria-label={ariaLabel}>
      <button
        type="button"
        className={styles.btn}
        onClick={handleDecrement}
        disabled={disabled || value <= min}
        aria-label={`Diminuer${suffixe}`}
      >
        −
      </button>
      <input
        type="number"
        className={styles.input}
        value={inputValue}
        onChange={handleChange}
        onBlur={handleBlur}
        min={min}
        max={max}
        disabled={disabled}
        aria-label={inputLabel}
      />
      <button
        type="button"
        className={styles.btn}
        onClick={handleIncrement}
        disabled={disabled || value >= max}
        aria-label={`Augmenter${suffixe}`}
      >
        +
      </button>
    </div>
  )
}
