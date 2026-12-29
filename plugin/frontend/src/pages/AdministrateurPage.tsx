import styles from './Pages.module.css'
import { GestionChecklists } from '../components/administrateur/GestionChecklists'

/** Layout administrateur : gestion des checklists */
export function AdministrateurPage() {
  return (
    <div className={styles.desktopPage}>
      <div className={styles.desktopContainer}>
        <h1>☑️ Checklists</h1>
        <GestionChecklists />
      </div>
    </div>
  )
}
