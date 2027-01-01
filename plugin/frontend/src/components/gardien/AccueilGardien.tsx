import { formatDuree } from '../../utils/calcul'
import { useState } from 'react'
import styles from './Gardien.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { useSejourList } from '../../hooks/useSejour'
import type { Sejour } from '../../types'
import { FactureGardien } from './FactureGardien'
import { statutAffiche } from '../../utils/statut'
import { factureVerrouille } from '../../utils/facture'

interface AccueilGardienProps {
  onSelectSejour: (sejourId: string, facturee?: boolean) => void
  onSelectChecklist: (sejourId: string) => void
  onSelectReservation: (sejourId: string) => void
}

export function AccueilGardien({ onSelectSejour, onSelectChecklist, onSelectReservation }: AccueilGardienProps) {
  const [showAll, setShowAll] = useState(false)

  const { sejours: tous, loading, error } = useSejourList({
    actifOnly: !showAll,
    sort: 'asc',
  })

  if (loading) return <LoadingSpinner message="Chargement des séjours..." />
  if (error) return <ErrorBanner message={error} />

  // L'API les masque déjà au seul gardien ; cet écran les masque aussi aux comptes à plusieurs rôles.
  const sejours = tous.filter((s) => s.statut !== 'ANNULE')

  const today = new Date().toISOString().slice(0, 10)

  const isPast = (s: Sejour) => s.dateDepart < today
  const isCurrent = (s: Sejour) => s.dateArrivee <= today && s.dateDepart >= today
  const highlightedId = sejours.find((s) => isCurrent(s))?.id ?? sejours.find((s) => !isPast(s))?.id

  const formatDate = (d: string) =>
    new Date(d).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' })

  return (
    <div className={styles.scrollArea}>
      {/* Toggle filtre */}
      <div className={styles.filterRow}>
        <button
          type="button"
          className={`${styles.filterChip} ${!showAll ? styles.filterChipActive : ''}`}
          onClick={() => setShowAll(false)}
        >
          En cours / à venir
        </button>
        <button
          type="button"
          className={`${styles.filterChip} ${showAll ? styles.filterChipActive : ''}`}
          onClick={() => setShowAll(true)}
        >
          Tous
        </button>
      </div>

      {sejours.length === 0 && (
        <div className={styles.emptyState}>
          <p>Aucun séjour {showAll ? '' : 'en cours ou à venir'}.</p>
        </div>
      )}

      {/* Liste des séjours */}
      <div className={styles.sejourList}>
        {sejours.map((sejour) => {
          const past = isPast(sejour)
          const highlighted = sejour.id === highlightedId
          const nonConfirme = sejour.statut === 'NON_CONFIRME'
          const statut = statutAffiche(sejour)
          const cardClass = [
            styles.sejourListCard,
            past ? styles.sejourCardDimmed : '',
            highlighted ? styles.sejourCardHighlighted : '',
          ].filter(Boolean).join(' ')

          return (
            <div key={sejour.id}>
            <button
              type="button"
              className={cardClass}
              onClick={() => onSelectSejour(sejour.id, factureVerrouille(sejour.factureStatut))}
              disabled={nonConfirme}
            >
              <div className={styles.sejourListHeader}>
                <div className={styles.sejourListDates}>
                  {formatDate(sejour.dateArrivee)} → {formatDate(sejour.dateDepart)}
                  <span className={styles.sejourListNuits}>
                    {formatDuree(sejour.nbNuits)}
                  </span>
                </div>
                <span className={styles.sejourListBadge} data-statut={statut.cle}>
                  {isCurrent(sejour) && '● '}{statut.libelle}
                </span>
              </div>
              <div className={styles.sejourListSecondary}>
                {nonConfirme ? 'Réservation en attente' : sejour.nomGroupe || sejour.nomLocataire}
                {sejour.objetSejour && <> — {sejour.objetSejour}</>}
              </div>
            </button>
            {!nonConfirme && (
              <>
                <button type="button" className={styles.libreBtn} onClick={() => onSelectChecklist(sejour.id)}>
                  ☑️ Checklist
                </button>
                <button type="button" className={styles.libreBtn} onClick={() => onSelectReservation(sejour.id)}>
                  📄 Bon de réservation
                </button>
                {sejour.factureActive && <FactureGardien sejourId={sejour.id} numero={sejour.factureActive} />}
              </>
            )}
            </div>
          )
        })}
      </div>
    </div>
  )
}
