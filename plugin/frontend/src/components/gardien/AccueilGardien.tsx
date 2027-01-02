import { formatDuree } from '../../utils/calcul'
import { useState } from 'react'
import styles from './Gardien.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { useSejourList } from '../../hooks/useSejour'
import type { Sejour } from '../../types'
import { FactureGardien } from './FactureGardien'
import { statutAffiche } from '../../utils/statut'
import { aujourdhui } from '../../utils/dates'
import { factureVerrouille } from '../../utils/facture'
import { MOBILE, useMediaQuery } from '../../hooks/useMediaQuery'

interface AccueilGardienProps {
  onSelectSejour: (sejourId: string, facturee?: boolean) => void
  onSelectChecklist: (sejourId: string) => void
  onSelectCompteRendu: (sejourId: string) => void
  onOuvrirTravaux: () => void
  onSelectReservation: (sejourId: string) => void
}

export function AccueilGardien({ onSelectSejour, onSelectChecklist, onSelectCompteRendu, onOuvrirTravaux, onSelectReservation }: AccueilGardienProps) {
  const [showAll, setShowAll] = useState(false)
  const mobile = useMediaQuery(MOBILE)

  const { sejours: tous, loading, error } = useSejourList({
    actifOnly: !showAll,
    sort: 'asc',
  })

  // Le dernier séjour terminé reste à remplir tant que le suivant n'est pas arrivé.
  const recents = useSejourList({ sort: 'desc' }).sejours

  if (loading) return <LoadingSpinner message="Chargement des séjours..." />
  if (error) return <ErrorBanner message={error} />

  const today = aujourdhui()

  const isPast = (s: Sejour) => s.dateDepart < today
  const isCurrent = (s: Sejour) => s.dateArrivee <= today && s.dateDepart >= today
  const confirmes = recents.filter((s) => s.statut !== 'ANNULE' && s.statut !== 'NON_CONFIRME')
  const dernier = confirmes.find((s) => isPast(s))
  const aRemplir = !showAll && dernier
    && !confirmes.some((s) => s.id !== dernier.id && s.dateArrivee >= dernier.dateDepart && s.dateArrivee <= today)
    ? dernier : null

  // L'API les masque déjà au seul gardien ; cet écran les masque aussi aux comptes à plusieurs rôles.
  const affiches = tous.filter((s) => s.statut !== 'ANNULE')
  // Le dernier séjour passé reste dans la vue par défaut : il se corrige encore (avec avertissement).
  const sejours = aRemplir && !affiches.some((s) => s.id === aRemplir.id) ? [aRemplir, ...affiches] : affiches
  const highlightedId = sejours.find((s) => isCurrent(s))?.id ?? sejours.find((s) => !isPast(s))?.id

  const formatDate = (d: string) =>
    new Date(d).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short' })

  return (
    <div className={styles.scrollArea}>
      {/* Toggle filtre */}
      <fieldset className={styles.filterRow}>
        <legend className="sr-only">Séjours affichés</legend>
        <label className={`${styles.filterChip} ${!showAll ? styles.filterChipActive : ''}`}>
          <input type="radio" className="sr-only" name="filtre-sejours" checked={!showAll} onChange={() => setShowAll(false)} />
          En cours / à venir
        </label>
        <label className={`${styles.filterChip} ${showAll ? styles.filterChipActive : ''}`}>
          <input type="radio" className="sr-only" name="filtre-sejours" checked={showAll} onChange={() => setShowAll(true)} />
          Tous
        </label>
      </fieldset>

      <button type="button" className={styles.libreBtn} onClick={onOuvrirTravaux}>
        <span aria-hidden="true">🔧</span> Travaux de la maison
      </button>

      {aRemplir && (
        <button type="button" className={styles.libreBtn} onClick={() => onSelectCompteRendu(aRemplir.id)}>
          <span aria-hidden="true">📝</span> Compte-rendu du dernier séjour ({formatDate(aRemplir.dateArrivee)}{' '}
          <span aria-hidden="true">→</span><span className="sr-only">au</span> {formatDate(aRemplir.dateDepart)})
        </button>
      )}

      {sejours.length === 0 && (
        <div className={styles.emptyState}>
          <p>Aucun séjour {showAll ? '' : 'en cours ou à venir'}.</p>
        </div>
      )}

      {/* Liste des séjours */}
      <ul className={styles.sejourList}>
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

          const actions = (
            <>
              <button type="button" className={styles.libreBtn} onClick={() => onSelectChecklist(sejour.id)}>
                <span aria-hidden="true">☑️</span> Checklist<span className="sr-only">, séjour du {formatDate(sejour.dateArrivee)}</span>
              </button>
              {sejour.dateArrivee <= today && (
                <button type="button" className={styles.libreBtn} onClick={() => onSelectCompteRendu(sejour.id)}>
                  <span aria-hidden="true">📝</span> Compte-rendu<span className="sr-only">, séjour du {formatDate(sejour.dateArrivee)}</span>
                </button>
              )}
              <button type="button" className={styles.libreBtn} onClick={() => onSelectReservation(sejour.id)}>
                <span aria-hidden="true">📄</span> Bon de réservation<span className="sr-only">, séjour du {formatDate(sejour.dateArrivee)}</span>
              </button>
              {sejour.factureActive && <FactureGardien sejourId={sejour.id} numero={sejour.factureActive} />}
            </>
          )
          const groupe = nonConfirme ? 'Réservation en attente' : sejour.nomGroupe || sejour.nomLocataire
          const personne = !nonConfirme && sejour.nomGroupe ? sejour.nomLocataire : null
          // « À venir » va de soi dans cette liste : seuls les autres statuts sont signalés.
          const avecBadge = statut.libelle !== 'À venir'

          return (
            <li key={sejour.id}>
            <button
              type="button"
              className={cardClass}
              onClick={() => onSelectSejour(sejour.id, factureVerrouille(sejour.factureStatut, !!sejour.factureEnCorrection))}
              disabled={nonConfirme}
            >
              <div className={styles.sejourListDates}>
                <span>{formatDate(sejour.dateArrivee)}</span> <span aria-hidden="true">→</span><span className="sr-only">au</span> <span>{formatDate(sejour.dateDepart)}</span>
              </div>
              <div className={styles.sejourListGroupe}>
                {groupe}
                {personne && <span className={styles.sejourListPersonne}> — {personne}</span>}
              </div>
              <div className={styles.sejourListSecondary}>
                <span className={styles.sejourListNuits}>{formatDuree(sejour.nbNuits)}</span>
                {sejour.objetSejour && <span>{sejour.objetSejour}</span>}
                {highlighted && !isCurrent(sejour) && <span className="sr-only">Prochain séjour</span>}
                {avecBadge && (
                  <span className={styles.sejourListBadge} data-statut={statut.cle}>
                    {isCurrent(sejour) && <span aria-hidden="true">● </span>}{isCurrent(sejour) && statut.libelle !== 'En cours' && <span className="sr-only">En cours · </span>}{past && statut.cle !== 'TERMINE' && 'Passé · '}{statut.libelle}
                  </span>
                )}
              </div>
            </button>
            {!nonConfirme && (mobile ? (
              <details className={styles.menuActions}>
                <summary className={styles.libreBtn}>
                  <span aria-hidden="true">☰</span> Actions<span className="sr-only">, séjour du {formatDate(sejour.dateArrivee)}</span>
                </summary>
                <div className={styles.menuContenu}>{actions}</div>
              </details>
            ) : actions)}
            </li>
          )
        })}
      </ul>
    </div>
  )
}
