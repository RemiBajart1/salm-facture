import styles from './Gardien.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { useSejourByIdOrCurrent } from '../../hooks/useSejour'
import { phaseSejour } from '../../utils/dates'
import type { ReactNode } from 'react'

interface Props {
  sejourId?: string
  confirme: boolean
  onConfirmer: () => void
  onRetour: () => void
  children: ReactNode
}

/** Hors des dates du séjour, la saisie reste permise après confirmation : rien n'est bloqué. */
export function ConfirmationDates({ sejourId, confirme, onConfirmer, onRetour, children }: Props) {
  const { sejour, loading, error } = useSejourByIdOrCurrent(sejourId)

  if (confirme) return <>{children}</>
  if (loading) return <LoadingSpinner message="Chargement du séjour..." />
  if (error || !sejour) return <ErrorBanner message={error ?? 'Séjour introuvable'} />

  const phase = phaseSejour(sejour)
  if (phase === 'EN_COURS') return <>{children}</>

  return (
    <div className={styles.scrollArea}>
      <div role="alert" className={styles.warnBox}>
        <span aria-hidden="true">⚠️</span>
        <span>Attention, vous modifiez un séjour <strong>{phase === 'PASSE' ? 'passé' : 'futur'}</strong>.</span>
      </div>
      <button type="button" className="btn-primary" onClick={onConfirmer}>Oui, je modifie ce séjour</button>
      <button type="button" className="btn-secondary" onClick={onRetour}>Retour</button>
    </div>
  )
}
