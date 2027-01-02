import { NavLink } from 'react-router'
import { useAuth } from '../../contexts/AuthContext'
import { ROLE_LABELS, ROLE_ROUTES } from '../../utils/roles'
import styles from './RoleSwitcher.module.css'

/** Passage d'un écran à l'autre, affiché seulement en cas de rôles cumulés. */
export function RoleSwitcher() {
  const { user } = useAuth()
  if (!user || user.roles.length < 2) return null

  return (
    <nav className={styles.switcher} aria-label="Changer d'écran">
      {user.roles.map((role) => (
        <NavLink
          key={role}
          to={ROLE_ROUTES[role]}
          className={({ isActive }) => `${styles.link} ${isActive ? styles.active : ''}`}
        >
          {ROLE_LABELS[role]}
        </NavLink>
      ))}
    </nav>
  )
}
