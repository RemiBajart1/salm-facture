import React from 'react'
import ReactDOM from 'react-dom/client'
import { CalendrierDisponibilites } from './components/public/CalendrierDisponibilites'

// Point d'entrée des pages publiques du site : ni jeton, ni routeur, ni styles de l'application.
document.querySelectorAll<HTMLElement>('.locagest-public').forEach((racine) => {
  ReactDOM.createRoot(racine).render(
    <React.StrictMode>
      <CalendrierDisponibilites apiBase={racine.dataset.api ?? '/wp-json/locagest/v1'} />
    </React.StrictMode>,
  )
})
