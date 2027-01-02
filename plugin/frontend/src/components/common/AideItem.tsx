import styles from './AideItem.module.css'

/** « (?) » dépliant le texte d'aide d'un item ; rien si aucune aide n'est saisie. */
export function AideItem({ libelle, aide }: { libelle: string; aide: string }) {
  if (!aide) return null
  return (
    <details className={styles.aide}>
      <summary className={styles.bouton}>
        <span aria-hidden="true">?</span>
        <span className="sr-only">Aide : {libelle}</span>
      </summary>
      <p className={styles.texte}>{aide}</p>
    </details>
  )
}
