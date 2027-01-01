import { useId, useState } from 'react'
import styles from './NumberInput.module.css'

interface NumberInputProps {
  value: number
  onChange: (value: number) => void
  min?: number
  max?: number
  disabled?: boolean
  /** Nom du champ, lu par les lecteurs d'écran */
  libelle: string
  /** Complète « Diminuer » / « Augmenter » ; à défaut, le libellé */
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
  libelle,
  suffixeBoutons,
  onVide,
}: NumberInputProps) {
  const id = useId()
  const [inputValue, setInputValue] = useState(String(value))

  // Resynchronisation pendant le rendu : un effet différé pourrait écraser une saisie en cours
  const [valeurAffichee, setValeurAffichee] = useState(value)
  if (value !== valeurAffichee) {
    setValeurAffichee(value)
    setInputValue(String(value))
  }

  const suffixe = suffixeBoutons ?? libelle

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
    <div className={styles.container}>
      <button
        type="button"
        className={styles.btn}
        onClick={handleDecrement}
        disabled={disabled || value <= min}
      >
        <span aria-hidden="true">−</span>
        <span className="sr-only">Diminuer {suffixe}</span>
      </button>
      <label className="sr-only" htmlFor={id}>{libelle}</label>
      <input
        id={id}
        type="number"
        className={styles.input}
        value={inputValue}
        onChange={handleChange}
        onBlur={handleBlur}
        min={min}
        max={max}
        disabled={disabled}
      />
      <button
        type="button"
        className={styles.btn}
        onClick={handleIncrement}
        disabled={disabled || value >= max}
      >
        <span aria-hidden="true">+</span>
        <span className="sr-only">Augmenter {suffixe}</span>
      </button>
    </div>
  )
}
