import { Navigate, Route, Routes } from 'react-router'
import { useAuth } from './contexts/AuthContext'
import { useRouteDansHistorique } from './hooks/useRouteDansHistorique'
import { RoleSwitcher } from './components/common/RoleSwitcher'
import { SignalementBug } from './components/common/SignalementBug'
import { ROLE_ROUTES } from './utils/roles'
import { GardienPage } from './pages/GardienPage'
import { ResponsablePage } from './pages/ResponsablePage'
import { TresorierPage } from './pages/TresorierPage'
import { AdministrateurPage } from './pages/AdministrateurPage'
import { NouveautesPage } from './pages/NouveautesPage'
import type { UserRole } from './contexts/AuthContext'

function RoleRedirect() {
  const { user } = useAuth()
  if (!user) return null
  return <Navigate to={ROLE_ROUTES[user.roles[0]!]} replace />
}

function ProtectedRoute({
  children,
  allowedRoles,
}: {
  children: React.ReactNode
  allowedRoles: UserRole[]
}) {
  const { user, loading } = useAuth()
  if (loading) return null
  if (!user) return null
  if (!allowedRoles.some((role) => user.roles.includes(role))) return <RoleRedirect />
  return <>{children}</>
}

export function App() {
  const { loading } = useAuth()
  useRouteDansHistorique(Boolean(window.locagestConfig?.embarque))
  if (loading) return null

  return (
    <>
      <RoleSwitcher />
      <SignalementBug />
      <Routes>
        <Route
          path="/gardien"
          element={<ProtectedRoute allowedRoles={['gardien']}><GardienPage /></ProtectedRoute>}
        />
        <Route
          path="/responsable"
          element={<ProtectedRoute allowedRoles={['resp_location']}><ResponsablePage /></ProtectedRoute>}
        />
        <Route
          path="/admin"
          element={<ProtectedRoute allowedRoles={['tresorier']}><TresorierPage /></ProtectedRoute>}
        />
        <Route
          path="/administrateur"
          element={<ProtectedRoute allowedRoles={['administrateur']}><AdministrateurPage /></ProtectedRoute>}
        />
        <Route
          path="/nouveautes"
          element={<ProtectedRoute allowedRoles={['gardien', 'resp_location', 'tresorier', 'administrateur']}><NouveautesPage /></ProtectedRoute>}
        />
        <Route path="/" element={<RoleRedirect />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </>
  )
}
