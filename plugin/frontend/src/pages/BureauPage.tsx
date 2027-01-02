import styles from './Pages.module.css'
import { Principal } from '../components/common/Principal'
import { LienNouveautes } from '../components/common/LienNouveautes'

/** Gabarit des écrans de gestion : un titre, le contenu, l'accès aux nouveautés. */
export function BureauPage({ titre, children }: { titre: string; children: React.ReactNode }) {
  return (
    <div className={styles.desktopPage}>
      <Principal className={styles.desktopContainer}>
        <h1 className="sr-only">{titre}</h1>
        {children}
        <LienNouveautes />
      </Principal>
    </div>
  )
}
