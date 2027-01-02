import { useOnglet } from '../hooks/useOnglet'
import styles from './Pages.module.css'
import { Principal } from '../components/common/Principal'
import { LienNouveautes } from '../components/common/LienNouveautes'
import { Icone } from '../components/common/Icone'
import { TarifsPersonne } from '../components/tresorier/TarifsPersonne'
import { ItemsSupplements } from '../components/tresorier/ItemsSupplements'
import { ConfigSite } from '../components/tresorier/ConfigSite'
import { Dashboard } from '../components/tresorier/Dashboard'
import { SejoursFactures } from '../components/responsable/SejoursFactures'

const ONGLETS = ['tarifs', 'items', 'config', 'dashboard', 'sejours'] as const

/** Layout trésorier */
export function TresorierPage() {
  const [tab, setTab] = useOnglet(ONGLETS)

  return (
    <div className={styles.desktopPage}>
      <Principal className={styles.desktopContainer}>
        <h1 className="sr-only">Trésorerie</h1>
        <nav className={styles.desktopTabs} aria-label="Rubriques">
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'tarifs' ? styles.dtabActive : ''}`}
            onClick={() => setTab('tarifs')}
            aria-current={tab === 'tarifs' ? 'page' : undefined}
          >
            <Icone>💶</Icone> Tarifs / personne
          </button>
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'items' ? styles.dtabActive : ''}`}
            onClick={() => setTab('items')}
            aria-current={tab === 'items' ? 'page' : undefined}
          >
            <Icone>📦</Icone> Items suppléments
          </button>
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'config' ? styles.dtabActive : ''}`}
            onClick={() => setTab('config')}
            aria-current={tab === 'config' ? 'page' : undefined}
          >
            <Icone>⚙️</Icone> Configuration site
          </button>
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'dashboard' ? styles.dtabActive : ''}`}
            onClick={() => setTab('dashboard')}
            aria-current={tab === 'dashboard' ? 'page' : undefined}
          >
            <Icone>📊</Icone> Tableau de bord
          </button>
          <button
            type="button"
            className={`${styles.dtab} ${tab === 'sejours' ? styles.dtabActive : ''}`}
            onClick={() => setTab('sejours')}
            aria-current={tab === 'sejours' ? 'page' : undefined}
          >
            <Icone>🗂️</Icone> Séjours &amp; factures
          </button>
        </nav>

        {tab === 'tarifs'    && <TarifsPersonne />}
        {tab === 'items'     && <ItemsSupplements />}
        {tab === 'config'    && <ConfigSite />}
        {tab === 'dashboard' && <Dashboard />}
        {tab === 'sejours'   && <SejoursFactures />}
        <LienNouveautes />
      </Principal>
    </div>
  )
}
