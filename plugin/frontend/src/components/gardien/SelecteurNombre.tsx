import styles from '../common/NumberInput.module.css'
import { useSaisieNombre } from '../../hooks/useSaisieNombre'

interface SelecteurNombreProps {
  id: string
  libelle: string
  max: number
  /** Aide à la saisie des boutons : la saisie directe accepte tout nombre entier. */
  pas: number
  /** Noms des boutons, complétés du libellé */
  retirer: string
  ajouter: string
  /** Chaîne vide tant que rien n'est relevé */
  valeur: string
  disabled: boolean
  onChange: (valeur: string) => void
  onValider: (valeur: string) => void
  'aria-invalid'?: boolean
  'aria-describedby'?: string
}

/** Relevé entier de 0 à max : boutons − / +, ou saisie directe. */
export function SelecteurNombre({ id, libelle, max, pas, retirer, ajouter, valeur, disabled, onChange, onValider, ...aria }: SelecteurNombreProps) {
  const nombre = Number(valeur) || 0
  const saisie = useSaisieNombre('entier', valeur)

  const ajuster = (delta: number) => {
    saisie.effacer()
    const nouvelle = String(Math.min(max, Math.max(0, nombre + delta)))
    onChange(nouvelle)
    onValider(nouvelle)
  }

  return (
    <>
    <div className={styles.container}>
      <button type="button" className={styles.btn} disabled={disabled || nombre <= 0} onClick={() => ajuster(-pas)}>
        <span aria-hidden="true">−</span>
        <span className="sr-only">{retirer} : {libelle}</span>
      </button>
      <input {...saisie.aria} {...aria} id={id} type="text" inputMode="numeric" className={styles.input} value={valeur} disabled={disabled}
        onChange={(e) => onChange(saisie.filtrer(e.target.value))}
        onFocus={saisie.effacer}
        onBlur={(e) => onValider(e.target.value)} />
      <button type="button" className={styles.btn} disabled={disabled || nombre >= max} onClick={() => ajuster(pas)}>
        <span aria-hidden="true">+</span>
        <span className="sr-only">{ajouter} : {libelle}</span>
      </button>
    </div>
    {saisie.message}
    </>
  )
}
