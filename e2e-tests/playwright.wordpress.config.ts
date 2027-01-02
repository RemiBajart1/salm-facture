import { defineConfig, devices } from '@playwright/test'

/**
 * Parcours sur un vrai WordPress (API et PDF réels), à lancer sur une base jetable :
 * les tests créent des comptes de séjours et des factures, qui ne s'effacent pas.
 *   E2E_WP_URL=http://localhost:18080 E2E_WP_PASSWORD=… npx playwright test -c playwright.wordpress.config.ts
 */
export default defineConfig({
  testDir: './specs-wp',
  workers: 1,
  timeout: 120_000,
  reporter: 'list',
  use: {
    ...devices['Desktop Chrome'],
    baseURL: process.env.E2E_WP_URL ?? 'http://localhost:18080',
    screenshot: 'only-on-failure',
  },
})
