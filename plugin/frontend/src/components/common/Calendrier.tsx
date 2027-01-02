import { useRef, useState, type ReactNode } from 'react'
import styles from './Calendrier.module.css'
import { enDate, moisApres } from '../../utils/disponibilites'

/** Le calendrier va jusqu'à trois ans à l'avance. */
const MOIS_MAX = 36

const JOURS = ['lun', 'mar', 'mer', 'jeu', 'ven', 'sam', 'dim']

/** Ce qu'affiche une date : l'état ne repose jamais sur la seule couleur. */
export interface CaseJour {
  classe: string
  /** Repère visible sous le numéro du jour */
  repere?: string
  /** Second repère, dans le coin */
  coin?: string
  /** Texte lu après la date */
  description: string
}

export interface EntreeLegende {
  repere: ReactNode
  classe: string
  libelle: string
}

interface Props {
  /** Date du jour (AAAA-MM-JJ) : les dates antérieures sont grisées */
  jourCourant: string
  jour: (date: string) => CaseJour
  legende: EntreeLegende[]
  /** Rend les dates choisissables */
  onChoisir?: (date: string) => void
  choisi?: string | null
}

const joindre = (...classes: (string | false | undefined)[]) => classes.filter(Boolean).join(' ')

function Mois({ premier, jourCourant, jour, onChoisir, choisi }: Omit<Props, 'legende'> & { premier: Date }) {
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
              const date = enDate(d)
              const passe = date < jourCourant
              const c = passe ? { classe: styles.passe!, description: 'passé' } as CaseJour : jour(date)
              const contenu = (
                <>
                  <span aria-hidden="true">{d.getDate()}</span>
                  {c.repere && <small aria-hidden="true">{c.repere}</small>}
                  {c.coin && <i className={styles.coin} aria-hidden="true">{c.coin}</i>}
                  <span className={styles.lecteur}>
                    {d.toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })} : {c.description}
                    {choisi === date && ', sélectionné'}
                  </span>
                </>
              )
              const classe = joindre(styles.jour, c.classe, choisi === date && styles.choisi)
              return (
                <td key={i}>
                  {onChoisir && !passe
                    ? <button type="button" className={classe} aria-current={date === jourCourant ? 'date' : undefined}
                        onClick={() => onChoisir(date)}>{contenu}</button>
                    : <span className={classe}>{contenu}</span>}
                </td>
              )
            })}
          </tr>
        ))}
      </tbody>
    </table>
  )
}

/** Deux mois si la place suffit, navigation et légende. Partagé par le calendrier public et le planning. */
export function Calendrier({ legende, ...mois }: Props) {
  const [decalage, setDecalage] = useState(0)
  const precedent = useRef<HTMLButtonElement>(null)
  const suivant = useRef<HTMLButtonElement>(null)

  const aller = (cible: number) => {
    setDecalage(cible)
    // Le bouton activé se désactive en bout de course : le focus passe à l'autre
    if (cible === 0) suivant.current?.focus()
    if (cible === MOIS_MAX) precedent.current?.focus()
  }

  return (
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
        {[0, 1].map((i) => <Mois key={i} {...mois} premier={moisApres(mois.jourCourant, decalage + i)} />)}
      </div>
      <ul className={styles.legende}>
        {legende.map(({ repere, classe, libelle }) => (
          <li key={libelle}>
            <span className={joindre(styles.jour, classe)} aria-hidden="true">{repere}</span> {libelle}
          </li>
        ))}
      </ul>
    </>
  )
}
