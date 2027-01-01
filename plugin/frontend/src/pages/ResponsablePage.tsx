import { useState } from 'react'
import styles from './Pages.module.css'
import { Principal } from '../components/common/Principal'
import { Icone } from '../components/common/Icone'
import { NouveauSejour } from '../components/responsable/NouveauSejour'
import { LignesLibres } from '../components/responsable/LignesLibres'
import { SejoursFactures } from '../components/responsable/SejoursFactures'

type ResponsableTab = 'nouveau' | 'confirmer' | 'sejours'

/** Layout responsable location */
export function ResponsablePage() {
  const [tab, setTab] = useState<ResponsableTab>('nouveau')

  return (
    <div className={styles.desktopPage}>
      <Principal className={styles.desktopContainer}>
        <h1 className="sr-only">Location</h1>
        <nav className={styles.desktopTabs} aria-label="Rubriques">
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'nouveau' ? styles.dtabActive : ''}`}
            onClick={() => setTab('nouveau')}
            aria-current={tab === 'nouveau' ? 'page' : undefined}
          >
            <Icone>📋</Icone> Nouveau séjour
          </button>
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'confirmer' ? styles.dtabActive : ''}`}
            onClick={() => setTab('confirmer')}
            aria-current={tab === 'confirmer' ? 'page' : undefined}
          >
            <Icone>⚠️</Icone> À confirmer
          </button>
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'sejours' ? styles.dtabActive : ''}`}
            onClick={() => setTab('sejours')}
            aria-current={tab === 'sejours' ? 'page' : undefined}
          >
            <Icone>📊</Icone> Séjours &amp; factures
          </button>
        </nav>

        {tab === 'nouveau'   && <NouveauSejour />}
        {tab === 'confirmer' && <LignesLibres />}
        {tab === 'sejours'   && <SejoursFactures />}
      </Principal>
    </div>
  )
}
