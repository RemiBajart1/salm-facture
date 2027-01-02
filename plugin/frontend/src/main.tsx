import React from 'react'
import ReactDOM from 'react-dom/client'
import { App } from './App'
import { AuthProvider } from './contexts/AuthContext'
import { choisirRouteur, reglagesRouteur } from './utils/routeur'
import './styles/globals.css'

// En mode dev, simule l'injection WordPress si absent
// Changer roles pour tester un autre rôle :
//   ['locagest_resp_location'] | ['locagest_tresorier']
// Rôles cumulés : ['locagest_gardien', 'locagest_tresorier']
if (import.meta.env.DEV && !window.locagestConfig) {
  window.locagestConfig = {
    apiBase: '/wp-json/locagest/v1',
    token:   'mock-jwt-locagest_gardien',
    roles:   ['locagest_gardien'],
    userEmail: 'gardien@test.fr',
    username:  'gardien',
    signalement: true,
  }
}

async function enableMocking() {
  if (!import.meta.env.DEV) return
  if (import.meta.env.VITE_USE_MOCK === 'false') return
  const { worker } = await import('./mocks/browser')
  return worker.start({ onUnhandledFrame: 'bypass' })
}

enableMocking().then(() => {
  const Router = choisirRouteur(window.locagestConfig?.embarque)
  ReactDOM.createRoot(document.getElementById('locagest-root')!).render(
    <React.StrictMode>
      <Router {...reglagesRouteur(window.locagestConfig?.embarque)}>
        <AuthProvider>
          <App />
        </AuthProvider>
      </Router>
    </React.StrictMode>,
  )
})
