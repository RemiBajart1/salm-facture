import { useAuth, type UserRole } from '../contexts/AuthContext'
import { useOnglet } from '../hooks/useOnglet'
import { autorise } from '../utils/menu'
import styles from './Pages.module.css'
import { BureauPage } from './BureauPage'
import { ConfigSite } from '../components/tresorier/ConfigSite'
import { TarifsPersonne } from '../components/tresorier/TarifsPersonne'
import { ItemsSupplements } from '../components/tresorier/ItemsSupplements'
import { GestionChecklists } from '../components/administrateur/GestionChecklists'
import { GestionPieces } from '../components/administrateur/GestionPieces'
import { estReglageBon, estReglageFacturation, estReglageGeneral } from '../utils/reglages'

interface Onglet {
  id: string
  libelle: string
  roles: UserRole[]
  contenu: () => React.ReactNode
}

const ONGLETS: Onglet[] = [
  { id: 'facturation', libelle: 'Données facturation', roles: ['tresorier'],
    contenu: () => <ConfigSite key="facturation" titre="Données facturation" filtre={estReglageFacturation} /> },
  { id: 'tarifs', libelle: 'Tarifs / personne', roles: ['tresorier'], contenu: () => <TarifsPersonne /> },
  { id: 'items', libelle: 'Items', roles: ['tresorier'], contenu: () => <ItemsSupplements /> },
  { id: 'checklist', libelle: 'Checklist', roles: ['administrateur'], contenu: () => <GestionChecklists /> },
  { id: 'pieces', libelle: 'Pièces', roles: ['administrateur'], contenu: () => <GestionPieces /> },
  { id: 'bon', libelle: 'Bon de réservation', roles: ['tresorier', 'resp_location'],
    contenu: () => <ConfigSite key="bon" titre="Bon de réservation" filtre={estReglageBon} /> },
  { id: 'general', libelle: 'Général', roles: ['tresorier'],
    contenu: () => <ConfigSite key="general" titre="Général" filtre={estReglageGeneral} /> },
]

export function ConfigurationPage() {
  const { user } = useAuth()
  const visibles = ONGLETS.filter((o) => autorise(user?.roles ?? [], o.roles))
  // La route n'est ouverte qu'aux rôles qui ont au moins un sous-onglet.
  const [actif, choisir] = useOnglet(visibles.map((o) => o.id) as [string, ...string[]])

  return (
    <BureauPage titre="Configuration">
      <nav className={styles.desktopTabs} aria-label="Rubriques de configuration">
        {visibles.map((o) => (
          <button
            key={o.id}
            type="button"
            className={`${styles.dtab} ${actif === o.id ? styles.dtabActive : ''}`}
            onClick={() => choisir(o.id)}
            aria-current={actif === o.id ? 'page' : undefined}
          >
            {o.libelle}
          </button>
        ))}
      </nav>
      {visibles.find((o) => o.id === actif)?.contenu()}
    </BureauPage>
  )
}
