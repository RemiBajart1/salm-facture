import styles from './Pages.module.css'
import { Principal } from '../components/common/Principal'
import { Icone } from '../components/common/Icone'
import { GestionChecklists } from '../components/administrateur/GestionChecklists'

/** Layout administrateur : gestion des checklists */
export function AdministrateurPage() {
  return (
    <div className={styles.desktopPage}>
      <Principal className={styles.desktopContainer}>
        <h1><Icone>☑️</Icone> Checklists</h1>
        <GestionChecklists />
      </Principal>
    </div>
  )
}
