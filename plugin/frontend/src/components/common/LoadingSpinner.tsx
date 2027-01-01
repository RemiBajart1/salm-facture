import styles from './LoadingSpinner.module.css'

interface LoadingSpinnerProps {
  message?: string
}

/** Indicateur de chargement centré */
export function LoadingSpinner({ message = 'Chargement...' }: LoadingSpinnerProps) {
  return (
    <output className={styles.container}>
      <span className={styles.spinner} aria-hidden="true" />
      <span className={styles.message}>{message}</span>
    </output>
  )
}
