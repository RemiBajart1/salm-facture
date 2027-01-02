import styles from './Pages.module.css'
import { Principal } from '../components/common/Principal'
import { LienNouveautes } from '../components/common/LienNouveautes'
import { Icone } from '../components/common/Icone'
import { GestionChecklists } from '../components/administrateur/GestionChecklists'
import { GestionPieces } from '../components/administrateur/GestionPieces'

/** Layout administrateur : gestion des checklists et des pièces */
export function AdministrateurPage() {
  return (
    <div className={styles.desktopPage}>
      <Principal className={styles.desktopContainer}>
        <h1>Administration</h1>
        <h2><Icone>☑️</Icone> Checklists</h2>
        <GestionChecklists />
        <h2><Icone>🏠</Icone> Pièces de la maison</h2>
        <GestionPieces />
        <LienNouveautes />
      </Principal>
    </div>
  )
}
