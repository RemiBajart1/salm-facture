import { defineConfig, devices } from '@playwright/test'

/**
 * Configuration Playwright pour les tests E2E LocaGest
 *
 * Le frontend doit tourner sur http://localhost:5173 (./dev-frontend.sh ou npm run dev
 * dans plugin/frontend) : les tests ne démarrent aucun serveur.
 */
export default defineConfig({
  testDir: './specs',
  fullyParallel: true,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 2 : 0,
  workers: process.env.CI ? 1 : undefined,
  reporter: [
    ['html', { outputFolder: './playwright-report' }],
    ['junit', { outputFile: './test-results/results.xml' }],
  ],
  use: {
    baseURL: 'http://localhost:5173',
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
    video: 'retain-on-failure',
  },

  projects: [
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
    },
  ],
})
