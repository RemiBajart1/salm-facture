import { NavLink } from 'react-router'
import { useAuth } from '../../contexts/AuthContext'
import { menuDe } from '../../utils/menu'
import styles from './MenuPrincipal.module.css'

/** Menu de l'application, limité aux droits du compte ; inutile avec un seul écran. */
export function MenuPrincipal() {
  const { user } = useAuth()
  const entrees = menuDe(user?.roles ?? [])
  if (entrees.length < 2) return null

  return (
    <nav className={styles.menu} aria-label="Menu principal">
      {entrees.map(({ route, libelle }) => (
        <NavLink
          key={route}
          to={route}
          className={({ isActive }) => `${styles.link} ${isActive ? styles.active : ''}`}
        >
          {libelle}
        </NavLink>
      ))}
    </nav>
  )
}
