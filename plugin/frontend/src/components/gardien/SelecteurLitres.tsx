import styles from '../common/NumberInput.module.css'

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

  const ajuster = (pas: number) => {
    const nouvelle = String(Math.min(LITRES_MAX, Math.max(0, litres + pas)))
    onChange(nouvelle)
    onValider(nouvelle)
  }

  return (
    <div className={styles.container}>
      <button type="button" className={styles.btn} disabled={disabled || valeur === '0'} onClick={() => ajuster(-PAS)}>
        <span aria-hidden="true">−</span>
        <span className="sr-only">Retirer 100 litres : {libelle}</span>
      </button>
      <input {...aria} id={id} type="number" className={styles.input} min={0} max={LITRES_MAX} value={valeur} disabled={disabled}
        onChange={(e) => onChange(e.target.value)} // Saisie illisible (« 12e ») : le navigateur rend une valeur vide, qui effacerait le relevé.
        onBlur={(e) => onValider(e.target.validity.badInput ? '?' : e.target.value)} />
      <button type="button" className={styles.btn} disabled={disabled || litres >= LITRES_MAX} onClick={() => ajuster(PAS)}>
        <span aria-hidden="true">+</span>
        <span className="sr-only">Ajouter 100 litres : {libelle}</span>
      </button>
    </div>
  )
}
