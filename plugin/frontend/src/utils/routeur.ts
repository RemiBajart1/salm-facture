import { HashRouter, MemoryRouter } from 'react-router'

/** Dans une page du site, les ancres du thème ne doivent pas changer d'écran. */
export function choisirRouteur(embarque: string | boolean | undefined) {
  return embarque ? MemoryRouter : HashRouter
}
