import { useEffect, useRef, useState } from 'react'
import { useEtatHistorique } from '../../hooks/useEtatHistorique'
import styles from '../gardien/Gardien.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { TravailForm } from './TravailForm'
import { TravailFiche } from './TravailFiche'
import { Pagination } from '../common/Pagination'
import { STATUTS, lieu, messagePhotos } from './statuts'
import { travailApi } from '../../services/api'
import type { Travail } from '../../types'

const jour = (date: string) => new Date(date).toLocaleDateString('fr-FR')

/** Liste des travaux de la maison, filtrable, avec signalement et suivi. */
export function Travaux() {
  const [travaux, setTravaux] = useState<Travail[] | null>(null)
  const [erreur, setErreur] = useState<string | null>(null)
  /** null : la liste ; 'nouveau' : le formulaire ; sinon l'identifiant de la fiche ouverte */
  const [ouvert, setOuvert] = useEtatHistorique<string | null>('travail', null)
  const [statut, setStatut] = useState('A_TRAITER')
  /** Écran courant, lu à la fin d'un envoi ; null si les travaux ont été quittés. */
  const courant = useRef<{ ouvert: string | null } | null>(null)
  useEffect(() => {
    courant.current = { ouvert }
    return () => { courant.current = null }
  }, [ouvert])
  const [filtreLieu, setFiltreLieu] = useState('')
  const [urgentsSeuls, setUrgentsSeuls] = useState(false)
  const [page, setPage] = useState(0)
  const [taille, setTaille] = useState(10)
  const [avertissement, setAvertissement] = useState('')
  /** Envoi d'un nouveau signalement en cours : le quitter ferait perdre le compte des photos en échec. */
  const [envoi, setEnvoi] = useState(false)
  /** Tout changement de filtre ramène à la première page. */
  function filtrer<T>(changer: (valeur: T) => void) {
    return (valeur: T) => { changer(valeur); setPage(0) }
  }

  useEffect(() => {
    if (ouvert !== null) return
    // Aussi après le « précédent » du navigateur : l'avertissement ne vaut que pour la fiche quittée.
    setAvertissement('')
    travailApi.lister()
      .then((liste) => { setTravaux(liste); setErreur(null) })
      .catch(() => setErreur('Impossible de charger les travaux.'))
  }, [ouvert])

  if (ouvert !== null) {
    return (
      <div className={styles.scrollArea}>
        <button type="button" className={styles.libreBtn} disabled={envoi} onClick={() => { setAvertissement(''); setOuvert(null) }}><span aria-hidden="true">←</span> Tous les travaux</button>
        {ouvert === 'nouveau' ? (
          <TravailForm
            brouillon="nouveau"
            onAnnuler={() => setOuvert(null)}
            onEnregistrer={async (saisie, photos, suivi) => {
              const { id, nonEnvoyees } = await travailApi.creer(saisie, photos, suivi)
              setAvertissement(messagePhotos(nonEnvoyees))
              // La fiche remplace le formulaire : « précédent » ne doit pas proposer de signaler à nouveau.
              if (courant.current) setOuvert(id, { remplacer: courant.current.ouvert === 'nouveau' })
            }}
            onEnvoi={setEnvoi}
          />
        ) : (
          <TravailFiche travailId={ouvert} avertissement={avertissement} />
        )}
      </div>
    )
  }

  if (!travaux) return erreur ? <ErrorBanner message={erreur} /> : <LoadingSpinner message="Chargement des travaux..." />

  const lieux = [...new Set(travaux.flatMap((t) => [t.categorie, lieu(t.categorie, t.piece)]))].sort()
  // Le lieu choisi peut avoir disparu (pièce changée) : le filtre ne doit pas rester actif sans se voir.
  const lieuActif = lieux.includes(filtreLieu) ? filtreLieu : ''
  const visibles = travaux
    .filter((t) =>
      (statut === '' || (statut === 'A_TRAITER' ? t.statut !== 'RESOLU' : t.statut === statut))
      && (lieuActif === '' || t.categorie === lieuActif || lieu(t.categorie, t.piece) === lieuActif)
      && (!urgentsSeuls || t.urgent))
    // Dernière activité d'abord : un signalement commenté remonte.
    .sort((a, b) => b.derniereActivite.localeCompare(a.derniereActivite) || Number(b.id) - Number(a.id))
  const nbPages = Math.max(1, Math.ceil(visibles.length / taille))
  const pageActive = Math.min(page, nbPages - 1)
  const affiches = visibles.slice(pageActive * taille, (pageActive + 1) * taille)

  return (
    <div className={styles.scrollArea}>
      {erreur && <ErrorBanner message={erreur} />}
      <button type="button" className="btn-primary" onClick={() => setOuvert('nouveau')}>+ Nouveau signalement</button>

      <div className={styles.formGroup}>
        <label className="sr-only" htmlFor="travaux-statut">Filtrer par statut</label>
        <select className={styles.formInput} id="travaux-statut" value={statut} onChange={(e) => filtrer(setStatut)(e.target.value)}>
          <option value="A_TRAITER">Non résolus</option>
          <option value="">Tous les statuts</option>
          {Object.entries(STATUTS).map(([valeur, libelle]) => <option key={valeur} value={valeur}>{libelle}</option>)}
        </select>
        <label className="sr-only" htmlFor="travaux-lieu">Filtrer par lieu</label>
        <select className={styles.formInput} id="travaux-lieu" value={lieuActif} onChange={(e) => filtrer(setFiltreLieu)(e.target.value)}>
          <option value="">Tous les lieux</option>
          {lieux.map((l) => <option key={l} value={l}>{l}</option>)}
        </select>
        <label style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '8px 0' }}>
          <input type="checkbox" style={{ width: 24, height: 24 }} checked={urgentsSeuls} onChange={(e) => filtrer(setUrgentsSeuls)(e.target.checked)} />
          Urgents seulement
        </label>
      </div>

      <output className={visibles.length === 0 ? styles.emptyState : 'sr-only'}>
        {visibles.length === 0 ? 'Aucun signalement.' : `${visibles.length} signalement(s)`}
      </output>
      <ul className={styles.sejourList}>
        {affiches.map((t) => (
          <li key={t.id}>
          <button type="button" className={styles.sejourListCard} onClick={() => setOuvert(t.id)}>
            <div className={styles.sejourListHeader}>
              <div className={styles.sejourListDates}>
                {t.urgent && <><span aria-hidden="true">🚨</span> <span className="sr-only">Urgent : </span></>}{t.titre}
              </div>
              <span className={styles.sejourListBadge}>{STATUTS[t.statut]}</span>
            </div>
            <div className={styles.sejourListSecondary}>
              {lieu(t.categorie, t.piece)} · {jour(t.date)}
            </div>
            <div className={styles.sejourListSecondary}>
              {t.nbReponses === 0 ? 'Aucune réponse'
                : `${t.nbReponses} réponse${t.nbReponses > 1 ? 's' : ''}, dernière le ${jour(t.derniereActivite)}`}
            </div>
          </button>
          </li>
        ))}
      </ul>
      <Pagination libelle="Signalements par page" taille={taille} onTaille={filtrer(setTaille)}
        page={pageActive} nbPages={nbPages} onPage={setPage} classeListe={styles.formInput!} classeBouton={styles.libreBtn!} />
    </div>
  )
}
