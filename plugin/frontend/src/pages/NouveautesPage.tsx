import { useEffect, useRef } from 'react'
import { Link, useLocation } from 'react-router'
import { Principal } from '../components/common/Principal'
import { VERSIONS } from '../data/versions'
import { usePleineLargeur } from '../hooks/usePleineLargeur'
import styles from './NouveautesPage.module.css'

const DELAI_DOUBLE_CLIC = 700
const RELEASES = 'https://github.com/RemiBajart1/salm-facture/releases'

const enFrancais = (date: string) =>
  new Date(`${date}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' })

/** Historique des versions, pour tous les rôles. */
export function NouveautesPage() {
  usePleineLargeur()
  const depuisApp = useLocation().state?.depuisApp === true
  // Un double clic ne doit pas reculer deux fois : le second quitterait l'application. Après un délai,
  // le lien resservira si le recul est resté sur cette page (ancre du thème).
  const dernierRecul = useRef(-Infinity)
  const titreRef = useRef<HTMLHeadingElement>(null)
  useEffect(() => titreRef.current?.focus(), [])

  return (
    <Principal className={styles.page}>
      <Link to="/" className={styles.lien} onClick={(e) => {
        // Venu de l'application : on recule, pour que « précédent » ne rouvre pas cette page.
        if (!depuisApp || e.metaKey || e.ctrlKey || e.shiftKey) return
        e.preventDefault()
        if (e.timeStamp - dernierRecul.current < DELAI_DOUBLE_CLIC) return
        dernierRecul.current = e.timeStamp
        window.history.back()
      }}>
        <span aria-hidden="true">← </span>Retour à l'accueil
      </Link>
      <h1 ref={titreRef} tabIndex={-1}>Nouveautés</h1>

      {VERSIONS.length === 0 && <p>Aucune version publiée pour le moment.</p>}

      {VERSIONS.map(({ version, date, lignes }, rang) => (
        <section key={version} className={styles.version}>
          <h2>Version {version}</h2>
          <p className={styles.date}>{enFrancais(date)}</p>
          <ul>
            {lignes.map((ligne, i) => <li key={i}>{ligne}</li>)}
          </ul>
          {/* La version installée n'a sa release qu'après la mise en production : lien vers la liste. */}
          <a
            href={rang === 0 ? RELEASES : `${RELEASES}/tag/v${version}`}
            target="_blank"
            rel="noreferrer"
            className={styles.lien}
          >
            Notes complètes<span className="sr-only"> de la version {version}</span> sur GitHub (nouvel onglet)
          </a>
        </section>
      ))}
    </Principal>
  )
}
