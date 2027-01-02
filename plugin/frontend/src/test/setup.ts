import '@testing-library/jest-dom/vitest'
import { server } from './server'

beforeAll(() => server.listen({ onUnhandledFrame: 'error' }))
afterEach(() => {
  server.resetHandlers()
  // L'historique survit d'un test à l'autre : un écran ouvert ne doit pas se retrouver dans le suivant.
  window.history.replaceState(null, '')
  sessionStorage.clear()
})
afterAll(() => server.close())
