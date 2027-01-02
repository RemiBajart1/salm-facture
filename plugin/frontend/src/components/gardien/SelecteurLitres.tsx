import styles from '../common/NumberInput.module.css'
import { useSaisieNombre } from '../../hooks/useSaisieNombre'

/** Aide à la saisie des boutons : la saisie directe accepte tout nombre entier. */
const PAS = 100
export const LITRES_MAX = 40000

interface SelecteurLitresProps {
  id: string
  libelle: string
  /** Chaîne vide tant que rien n'est relevé */
  valeur: string
  disabled: boolean
  onChange: (valeur: string) => void
  onValider: (valeur: string) => void
  'aria-invalid'?: boolean
  'aria-describedby'?: string
}

/** Relevé en litres, de 0 à LITRES_MAX : boutons − / + par 100 L, ou saisie directe. */
export function SelecteurLitres({ id, libelle, valeur, disabled, onChange, onValider, ...aria }: SelecteurLitresProps) {
  const litres = Number(valeur) || 0
  const saisie = useSaisieNombre('entier', valeur)

  const ajuster = (pas: number) => {
    saisie.effacer()
    const nouvelle = String(Math.min(LITRES_MAX, Math.max(0, litres + pas)))
    onChange(nouvelle)
    onValider(nouvelle)
  }

  return (
    <>
    <div className={styles.container}>
      <button type="button" className={styles.btn} disabled={disabled || litres <= 0} onClick={() => ajuster(-PAS)}>
        <span aria-hidden="true">−</span>
        <span className="sr-only">Retirer 100 litres : {libelle}</span>
      </button>
      <input {...saisie.aria} {...aria} id={id} type="text" inputMode="numeric" className={styles.input} value={valeur} disabled={disabled}
        onChange={(e) => onChange(saisie.filtrer(e.target.value))}
        onFocus={saisie.effacer}
        onBlur={(e) => onValider(e.target.value)} />
      <button type="button" className={styles.btn} disabled={disabled || litres >= LITRES_MAX} onClick={() => ajuster(PAS)}>
        <span aria-hidden="true">+</span>
        <span className="sr-only">Ajouter 100 litres : {libelle}</span>
      </button>
    </div>
    {saisie.message}
    </>
  )
}
