import { Navigate, Route, Routes } from 'react-router'
import { useAuth } from './contexts/AuthContext'
import { useRouteDansHistorique } from './hooks/useRouteDansHistorique'
import type { UserRole } from './contexts/AuthContext'
import { MenuPrincipal } from './components/common/MenuPrincipal'
import { SignalementBug } from './components/common/SignalementBug'
import { NouveauSejour } from './components/responsable/NouveauSejour'
import { SejoursFactures } from './components/responsable/SejoursFactures'
import { PlanningGardes } from './components/responsable/PlanningGardes'
import { DatesIndisponibles } from './components/responsable/DatesIndisponibles'
import { Dashboard } from './components/tresorier/Dashboard'
import { GardienPage } from './pages/GardienPage'
import { BureauPage } from './pages/BureauPage'
import { ConfigurationPage } from './pages/ConfigurationPage'
import { NouveautesPage } from './pages/NouveautesPage'
import { MENU, autorise, menuDe } from './utils/menu'

const ECRANS: Record<string, React.ReactNode> = {
  '/tableau-de-bord': <BureauPage titre="Tableau de bord"><Dashboard /></BureauPage>,
  '/gardien': <GardienPage />,
  '/nouveau-sejour': <BureauPage titre="Nouveau séjour"><NouveauSejour /></BureauPage>,
  '/sejours': <BureauPage titre="Séjours et factures"><SejoursFactures /></BureauPage>,
  '/planning': <BureauPage titre="Planning des gardes"><PlanningGardes /></BureauPage>,
  '/indisponibilites': <BureauPage titre="Dates indisponibles"><DatesIndisponibles /></BureauPage>,
  '/configuration': <ConfigurationPage />,
}

/** Premier écran du menu auquel le compte a droit. */
function Accueil() {
  const { user } = useAuth()
  const premiere = menuDe(user?.roles ?? [])[0]
  return premiere ? <Navigate to={premiere.route} replace /> : null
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
  if (!autorise(user.roles, allowedRoles)) return <Accueil />
  return <>{children}</>
}

export function App() {
  const { loading } = useAuth()
  useRouteDansHistorique(Boolean(window.locagestConfig?.embarque))
  if (loading) return null

  return (
    <>
      <MenuPrincipal />
      <SignalementBug />
      <Routes>
        {MENU.map(({ route, roles }) => (
          <Route key={route} path={route} element={<ProtectedRoute allowedRoles={roles}>{ECRANS[route]}</ProtectedRoute>} />
        ))}
        <Route
          path="/nouveautes"
          element={<ProtectedRoute allowedRoles={['gardien', 'resp_location', 'tresorier', 'administrateur']}><NouveautesPage /></ProtectedRoute>}
        />
        <Route path="/" element={<Accueil />} />
        <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
    </>
  )
}
