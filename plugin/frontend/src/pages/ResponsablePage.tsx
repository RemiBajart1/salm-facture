import { useOnglet } from '../hooks/useOnglet'
import styles from './Pages.module.css'
import { Principal } from '../components/common/Principal'
import { LienNouveautes } from '../components/common/LienNouveautes'
import { Icone } from '../components/common/Icone'
import { NouveauSejour } from '../components/responsable/NouveauSejour'
import { LignesLibres } from '../components/responsable/LignesLibres'
import { SejoursFactures } from '../components/responsable/SejoursFactures'
import { PlanningGardes } from '../components/responsable/PlanningGardes'
import { DatesIndisponibles } from '../components/responsable/DatesIndisponibles'

const ONGLETS = ['nouveau', 'confirmer', 'sejours', 'planning', 'indisponibilites'] as const

/** Layout responsable location */
export function ResponsablePage() {
  const [tab, setTab] = useOnglet(ONGLETS)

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
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'planning' ? styles.dtabActive : ''}`}
            onClick={() => setTab('planning')}
            aria-current={tab === 'planning' ? 'page' : undefined}
          >
            <Icone>🗓️</Icone> Planning des gardes
          </button>
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'indisponibilites' ? styles.dtabActive : ''}`}
            onClick={() => setTab('indisponibilites')}
            aria-current={tab === 'indisponibilites' ? 'page' : undefined}
          >
            <Icone>🚫</Icone> Dates indisponibles
          </button>
        </nav>

        {tab === 'nouveau'   && <NouveauSejour />}
        {tab === 'confirmer' && <LignesLibres />}
        {tab === 'sejours'   && <SejoursFactures />}
        {tab === 'planning'  && <PlanningGardes />}
        {tab === 'indisponibilites' && <DatesIndisponibles />}
        <LienNouveautes />
      </Principal>
    </div>
  )
}
