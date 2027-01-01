import { useEffect, useState } from 'react'
import styles from '../gardien/Gardien.module.css'
import { LoadingSpinner } from '../common/LoadingSpinner'
import { ErrorBanner } from '../common/ErrorBanner'
import { TravailForm } from './TravailForm'
import { TravailFiche } from './TravailFiche'
import { STATUTS } from './statuts'
import { travailApi } from '../../services/api'
import type { Travail } from '../../types'

/** Liste des travaux de la maison, filtrable, avec signalement et suivi. */
export function Travaux() {
  const [travaux, setTravaux] = useState<Travail[] | null>(null)
  const [erreur, setErreur] = useState<string | null>(null)
  /** null : la liste ; 'nouveau' : le formulaire ; sinon l'identifiant de la fiche ouverte */
  const [ouvert, setOuvert] = useState<string | null>(null)
  const [statut, setStatut] = useState('A_TRAITER')
  const [lieu, setLieu] = useState('')
  const [urgentsSeuls, setUrgentsSeuls] = useState(false)

  useEffect(() => {
    if (ouvert !== null) return
    travailApi.lister()
      .then((liste) => { setTravaux(liste); setErreur(null) })
      .catch(() => setErreur('Impossible de charger les travaux.'))
  }, [ouvert])

  if (ouvert !== null) {
    return (
      <div className={styles.scrollArea}>
        <button type="button" className={styles.libreBtn} onClick={() => setOuvert(null)}><span aria-hidden="true">←</span> Tous les travaux</button>
        {ouvert === 'nouveau' ? (
          <TravailForm
            brouillon="nouveau"
            onAnnuler={() => setOuvert(null)}
            // La fiche s'ouvre ensuite : c'est là qu'on ajoute les photos.
            onEnregistrer={async (saisie) => setOuvert(await travailApi.creer(saisie))}
          />
        ) : (
          <TravailFiche travailId={ouvert} />
        )}
      </div>
    )
  }

  if (!travaux) return erreur ? <ErrorBanner message={erreur} /> : <LoadingSpinner message="Chargement des travaux..." />

  const lieux = [...new Set(travaux.flatMap((t) => [t.categorie, `${t.categorie} — ${t.piece}`]))].sort()
  // Le lieu choisi peut avoir disparu (pièce changée) : le filtre ne doit pas rester actif sans se voir.
  const lieuActif = lieux.includes(lieu) ? lieu : ''
  const visibles = travaux.filter((t) =>
    (statut === '' || (statut === 'A_TRAITER' ? t.statut !== 'RESOLU' : t.statut === statut))
    && (lieuActif === '' || t.categorie === lieuActif || `${t.categorie} — ${t.piece}` === lieuActif)
    && (!urgentsSeuls || t.urgent))

  return (
    <div className={styles.scrollArea}>
      {erreur && <ErrorBanner message={erreur} />}
      <button type="button" className="btn-primary" onClick={() => setOuvert('nouveau')}>+ Nouveau signalement</button>

      <div className={styles.formGroup}>
        <label className="sr-only" htmlFor="travaux-statut">Filtrer par statut</label>
        <select className={styles.formInput} id="travaux-statut" value={statut} onChange={(e) => setStatut(e.target.value)}>
          <option value="A_TRAITER">Non résolus</option>
          <option value="">Tous les statuts</option>
          {Object.entries(STATUTS).map(([valeur, libelle]) => <option key={valeur} value={valeur}>{libelle}</option>)}
        </select>
        <label className="sr-only" htmlFor="travaux-lieu">Filtrer par lieu</label>
        <select className={styles.formInput} id="travaux-lieu" value={lieuActif} onChange={(e) => setLieu(e.target.value)}>
          <option value="">Tous les lieux</option>
          {lieux.map((l) => <option key={l} value={l}>{l}</option>)}
        </select>
        <label style={{ display: 'flex', gap: 8, alignItems: 'center', padding: '8px 0' }}>
          <input type="checkbox" style={{ width: 24, height: 24 }} checked={urgentsSeuls} onChange={(e) => setUrgentsSeuls(e.target.checked)} />
          Urgents seulement
        </label>
      </div>

      <output className={visibles.length === 0 ? styles.emptyState : 'sr-only'}>
        {visibles.length === 0 ? 'Aucun signalement.' : `${visibles.length} signalement(s)`}
      </output>
      <ul className={styles.sejourList}>
        {visibles.map((t) => (
          <li key={t.id}>
          <button type="button" className={styles.sejourListCard} onClick={() => setOuvert(t.id)}>
            <div className={styles.sejourListHeader}>
              <div className={styles.sejourListDates}>
                {t.urgent && <><span aria-hidden="true">🚨</span> <span className="sr-only">Urgent : </span></>}{t.titre}
              </div>
              <span className={styles.sejourListBadge}>{STATUTS[t.statut]}</span>
            </div>
            <div className={styles.sejourListSecondary}>
              {t.categorie} — {t.piece} · {new Date(t.date).toLocaleDateString('fr-FR')}
            </div>
          </button>
          </li>
        ))}
      </ul>
    </div>
  )
}
