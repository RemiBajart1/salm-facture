import type { UserRole } from '../contexts/AuthContext'

export interface EntreeMenu {
  route: string
  libelle: string
  roles: UserRole[]
}

/**
 * Menu unique de l'application : chaque entrée est visible selon les droits.
 * Répercuter tout changement dans `Plugin::PAGES_MENU` (barre du haut WordPress).
 */
export const MENU: EntreeMenu[] = [
  { route: '/tableau-de-bord', libelle: 'Tableau de bord', roles: ['tresorier'] },
  { route: '/gardien', libelle: 'Mes séjours', roles: ['gardien'] },
  { route: '/nouveau-sejour', libelle: 'Nouveau séjour', roles: ['resp_location'] },
  { route: '/sejours', libelle: 'Séjours & factures', roles: ['resp_location', 'tresorier'] },
  { route: '/planning', libelle: 'Planning des gardes', roles: ['resp_location'] },
  { route: '/indisponibilites', libelle: 'Dates indisponibles', roles: ['resp_location'] },
  { route: '/configuration', libelle: 'Configuration', roles: ['tresorier', 'resp_location', 'administrateur'] },
]

export const autorise = (roles: UserRole[], permis: UserRole[]) => permis.some((role) => roles.includes(role))

export const menuDe = (roles: UserRole[]) => MENU.filter((entree) => autorise(roles, entree.roles))
