import type { InputHTMLAttributes } from 'react'
import { useSaisieNombre } from '../../hooks/useSaisieNombre'
import type { FormatSaisie } from '../../utils/saisie'

type ChampNombreProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'onChange' | 'type' | 'value'> & {
  format: FormatSaisie
  value: string
  onChange: (valeur: string) => void
}

/** Champ texte qui n'admet que les caractères d'un nombre. */
export function ChampNombre({ format, onChange, onFocus, ...props }: ChampNombreProps) {
  const saisie = useSaisieNombre(format)
  return (
    <>
      <input
        inputMode={format === 'montant' ? 'decimal' : format === 'entier' ? 'numeric' : undefined}
        {...props}
        {...saisie.aria}
        type={format === 'telephone' ? 'tel' : 'text'}
        onChange={(e) => onChange(saisie.filtrer(e.target.value))}
        onFocus={(e) => { saisie.effacer(); onFocus?.(e) }}
      />
      {saisie.message}
    </>
  )
}
