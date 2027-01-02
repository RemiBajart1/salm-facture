import styles from './FilAriane.module.css'
import type { GardienStep } from '../../pages/GardienPage'

const ETAPES: { step: GardienStep; libelle: string }[] = [
  { step: 'coordonnees', libelle: 'Coordonnées' },
  { step: 'personnes', libelle: 'Participants' },
  { step: 'supplements', libelle: 'Suppléments' },
  { step: 'recapitulatif', libelle: 'Récapitulatif' },
]

/** Les quatre étapes de la facturation ; on peut revenir sur celles déjà passées. */
export function FilAriane({ step, onNavigate }: { step: GardienStep; onNavigate: (step: GardienStep) => void }) {
  const courante = ETAPES.findIndex((e) => e.step === step)
  if (courante < 0) return null

  return (
    <nav aria-label="Étapes de la facturation">
      <ol className={styles.fil}>
        {ETAPES.map((etape, i) => (
          <li key={etape.step} className={`${styles.etape} ${i === courante ? styles.courante : ''}`} aria-current={i === courante ? 'step' : undefined}>
            <span className={styles.numero} aria-hidden="true">{i < courante ? '✓' : i + 1}</span>
            {i < courante ? (
              <button type="button" className={styles.lien} onClick={() => onNavigate(etape.step)}>{etape.libelle}<span className="sr-only"> (terminée)</span></button>
            ) : (
              <span>{etape.libelle}</span>
            )}
          </li>
        ))}
      </ol>
    </nav>
  )
}
