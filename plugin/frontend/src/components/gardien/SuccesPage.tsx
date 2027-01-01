import styles from './Gardien.module.css'
import type { GardienStep } from '../../pages/GardienPage'
import type { Facture } from '../../types'

interface SuccesPageProps {
  onNavigate: (step: GardienStep) => void
  facture: Facture | null
}

/** G6 — Confirmation après règlement de la facture */
export function SuccesPage({ onNavigate, facture }: SuccesPageProps) {
  return (
    <div className={styles.successScreen}>
      <div className={styles.successCircle}>✓</div>
      <div className={styles.successTitle}>Facture réglée !</div>
      <div className={styles.successSub}>
        {facture && <>Facture <strong>{facture.numero}</strong><br /></>}
        {facture && (facture.emailEnvoye
          ? 'Envoyée par e-mail au locataire.'
          : "Aucun e-mail n'a pu être envoyé au locataire.")}
      </div>
      <button
        className="btn-secondary"
        style={{ width: '100%', marginTop: 8 }}
        onClick={() => onNavigate('accueil')}
      >
        Retour à l'accueil
      </button>
    </div>
  )
}
