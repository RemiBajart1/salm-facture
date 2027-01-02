import type { UserRole } from '../contexts/AuthContext'

export const ROLE_ROUTES: Record<UserRole, string> = {
  gardien:        '/gardien',
  resp_location:  '/responsable',
  tresorier:      '/admin',
  administrateur: '/administrateur',
}

export const ROLE_LABELS: Record<UserRole, string> = {
  gardien:        'Gardien',
  resp_location:  'Responsable location',
  tresorier:      'Trésorier',
  administrateur: 'Administration',
}
