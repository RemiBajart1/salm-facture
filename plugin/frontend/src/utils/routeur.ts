import { HashRouter, MemoryRouter } from 'react-router'

/** Dans une page du site, les ancres du thème ne doivent pas changer d'écran. */
export function choisirRouteur(embarque: string | boolean | undefined) {
  return embarque ? MemoryRouter : HashRouter
}

/** Après un rechargement, le routeur en mémoire reprend l'écran gardé par l'historique. */
export function reglagesRouteur(embarque: string | boolean | undefined) {
  const route: unknown = window.history.state?.locagest?.valeurs.route
  return embarque && typeof route === 'string' ? { initialEntries: [route] } : {}
}
