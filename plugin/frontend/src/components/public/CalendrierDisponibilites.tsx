import { useEffect, useRef, useState } from 'react'
import styles from './Calendrier.module.css'
import { aujourdhui } from '../../utils/dates'
import { decrire, enDate, etatJour, moisApres, symbole, type EtatJour, type Occupation } from '../../utils/disponibilites'

/** Le calendrier va jusqu'à trois ans à l'avance. */
const MOIS_MAX = 36

const JOURS = ['lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim']

function classes({ type, attente }: EtatJour): string {
  const parType = {
    LIBRE: '', INDISPONIBLE: styles.indisponible, RESERVE: styles.reserve, ATTENTE: '', JOURNEE: styles.reserve,
    ARRIVEE: styles.arrivee, DEPART: styles.depart,
  }
  return [styles.jour, parType[type], attente ? styles.attente : ''].filter(Boolean).join(' ')
}

function Mois({ premier, occupations, jourCourant }: { premier: Date; occupations: Occupation[]; jourCourant: string }) {
  const annee = premier.getFullYear()
  const mois = premier.getMonth()
  const nom = premier.toLocaleDateString('fr-FR', { month: 'long', year: 'numeric' })
  const vides = (premier.getDay() + 6) % 7
  const cases: (Date | null)[] = [
    ...Array<null>(vides).fill(null),
    ...Array.from({ length: new Date(annee, mois + 1, 0).getDate() }, (_, i) => new Date(annee, mois, i + 1)),
  ]
  while (cases.length % 7) cases.push(null)

  return (
    <table className={styles.mois}>
      <caption>{nom.charAt(0).toUpperCase() + nom.slice(1)}</caption>
      <thead>
        <tr>{JOURS.map((j) => <th key={j} scope="col">{j}</th>)}</tr>
      </thead>
      <tbody>
        {Array.from({ length: cases.length / 7 }, (_, semaine) => (
          <tr key={semaine}>
            {cases.slice(semaine * 7, semaine * 7 + 7).map((d, i) => {
              if (!d) return <td key={i} />
              const jour = enDate(d)
              const passe = jour < jourCourant
              const etat = etatJour(jour, occupations)
              return (
                <td key={i}>
                  <span className={passe ? `${styles.jour} ${styles.passe}` : classes(etat)}>
                    <span aria-hidden="true">{d.getDate()}</span>
                    {!passe && symbole(etat) && <small aria-hidden="true">{symbole(etat)}</small>}
                    <span className={styles.lecteur}>
                      {d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })} : {passe ? 'passé' : decrire(etat)}
                    </span>
                  </span>
                </td>
              )
            })}
          </tr>
        ))}
      </tbody>
    </table>
  )
}

const LEGENDE: [string, string, string][] = [
  ['12', '', 'Libre'],
  ['✕', styles.reserve!, 'Réservé'],
  ['?', styles.attente!, 'En attente'],
  ['–', styles.indisponible!, 'Indisponible'],
  ['arr.', styles.arrivee!, 'Arrivée d’un groupe'],
  ['dép.', styles.depart!, 'Départ d’un groupe'],
]

/** Calendrier public en consultation : aucune sélection, aucune donnée de locataire. */
export function CalendrierDisponibilites({ apiBase }: { apiBase: string }) {
  const [occupations, setOccupations] = useState<Occupation[] | null>(null)
  const [erreur, setErreur] = useState(false)
  const [decalage, setDecalage] = useState(0)
  const jourCourant = aujourdhui()
  const precedent = useRef<HTMLButtonElement>(null)
  const suivant = useRef<HTMLButtonElement>(null)

  const aller = (cible: number) => {
    setDecalage(cible)
    // Le bouton activé se désactive en bout de course : le focus passe à l'autre
    if (cible === 0) suivant.current?.focus()
    if (cible === MOIS_MAX) precedent.current?.focus()
  }

  useEffect(() => {
    fetch(`${apiBase.replace(/\/$/, '')}/disponibilites`)
      .then((r) => (r.ok ? (r.json() as Promise<Occupation[]>) : Promise.reject(new Error(String(r.status)))))
      .then(setOccupations)
      .catch(() => setErreur(true))
  }, [apiBase])

  return (
    <section className={styles.module}>
      <h2>Disponibilités de la maison</h2>
      {erreur && <p role="alert">Le calendrier ne peut pas être affiché pour le moment. Réessayez plus tard.</p>}
      {!erreur && !occupations && <output>Chargement du calendrier…</output>}
      {occupations && (
        <>
          <div className={styles.navigation}>
            <button type="button" ref={precedent} disabled={decalage === 0} onClick={() => aller(decalage - 1)}>
              <span aria-hidden="true">‹ </span>Mois précédent
            </button>
            <button type="button" ref={suivant} disabled={decalage >= MOIS_MAX} onClick={() => aller(decalage + 1)}>
              Mois suivant<span aria-hidden="true"> ›</span>
            </button>
          </div>
          <div className={styles.grille}>
            {[0, 1].map((i) => (
              <Mois key={i} premier={moisApres(jourCourant, decalage + i)} occupations={occupations} jourCourant={jourCourant} />
            ))}
          </div>
          <ul className={styles.legende}>
            {LEGENDE.map(([repere, classe, libelle]) => (
              <li key={libelle}>
                <span className={`${styles.jour} ${classe}`} aria-hidden="true">{repere}</span> {libelle}
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  )
}
