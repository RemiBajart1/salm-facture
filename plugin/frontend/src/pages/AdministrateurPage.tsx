import styles from './Pages.module.css'
import { Principal } from '../components/common/Principal'
import { Icone } from '../components/common/Icone'
import { GestionChecklists } from '../components/administrateur/GestionChecklists'
import { GestionPieces } from '../components/administrateur/GestionPieces'
import { ConfigHelloAsso } from '../components/common/ConfigHelloAsso'

/** Layout administrateur : checklists, pièces et paiement par carte */
export function AdministrateurPage() {
  return (
    <div className={styles.desktopPage}>
      <Principal className={styles.desktopContainer}>
        <h1>Administration</h1>
        <h2><Icone>☑️</Icone> Checklists</h2>
        <GestionChecklists />
        <h2><Icone>🏠</Icone> Pièces de la maison</h2>
        <GestionPieces />
        <ConfigHelloAsso />
      </Principal>
    </div>
  )
}
