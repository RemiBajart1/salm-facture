import { Link } from 'react-router'
import { VERSIONS } from '../../data/versions'
import styles from './LienNouveautes.module.css'

/** Accès discret aux notes de version, avec le numéro de la version installée. */
export function LienNouveautes() {
  const courante = VERSIONS[0]

  return (
    <footer className={styles.pied}>
      <Link to="/nouveautes" state={{ depuisApp: true }} className={styles.lien}>
        Nouveautés{courante && ` (version ${courante.version})`}
      </Link>
    </footer>
  )
}
