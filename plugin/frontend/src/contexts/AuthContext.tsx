import React, { createContext, useContext, useEffect, useState } from 'react'
import { useLocation } from 'react-router'

export type UserRole = 'gardien' | 'resp_location' | 'tresorier' | 'administrateur'

export interface AuthUser {
  username: string
  email: string
  /** Rôles cumulés ; le premier détermine l'écran d'accueil. */
  roles: UserRole[]
  token: string
}

interface AuthContextValue {
  user: AuthUser | null
  loading: boolean
}

const AuthContext = createContext<AuthContextValue | null>(null)

// L'ordre fixe la priorité de l'écran d'accueil quand plusieurs rôles sont cumulés.
const WP_ROLES: Record<string, UserRole> = {
  locagest_tresorier:      'tresorier',
  locagest_resp_location:  'resp_location',
  locagest_gardien:        'gardien',
  locagest_administrateur: 'administrateur',
}

/** Garde les rôles LocaGest ; les rôles WordPress standards sont ignorés. */
function rolesFromWP(wpRoles: string[]): UserRole[] {
  return Object.entries(WP_ROLES)
    .filter(([wpRole]) => wpRoles.includes(wpRole))
    .map(([, role]) => role)
}

// Écran demandé → rôle à activer, si le compte le possède.
const ROUTE_ROLES: Record<string, UserRole> = {
  '/gardien':        'gardien',
  '/responsable':    'resp_location',
  '/admin':          'tresorier',
  '/administrateur': 'administrateur',
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser]       = useState<AuthUser | null>(null)
  const [loading, setLoading] = useState(true)
  const { pathname } = useLocation()

  useEffect(() => {
    const cfg = window.locagestConfig

    // Token injecté par WP (ou mock dev) → session automatique
    const roles = rolesFromWP(cfg?.roles ?? [])
    if (cfg?.token && roles.length > 0) {
      const autoUser: AuthUser = {
        username: cfg.username  ?? cfg.userEmail ?? 'utilisateur',
        email:    cfg.userEmail ?? cfg.username  ?? '',
        roles,
        token: cfg.token,
      }
      setUser(autoUser)
    }
    // Aucune copie du jeton dans le navigateur : la session WordPress fait foi.
    setLoading(false)
  }, [])

  const demande = ROUTE_ROLES[pathname]
  const autorise = demande && window.locagestConfig?.roles?.some((r) => roleFromWP(r) === demande)
  const actif = user && autorise ? { ...user, role: demande } : user

  return (
    <AuthContext.Provider value={{ user: actif, loading }}>
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth(): AuthContextValue {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth doit être utilisé dans un AuthProvider')
  return ctx
}
