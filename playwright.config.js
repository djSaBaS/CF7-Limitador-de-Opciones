import { defineConfig } from '@playwright/test';

/**
 * Configuración de Playwright para CF7 Option Limiter
 * 
 * Los tests E2E verifican flujos críticos:
 * - Bloqueo de envío cuando opciones se agotan
 * - Liberación manual de opciones agotadas
 * - Edición con valores faltantes
 */
export default defineConfig({
  testDir: 'tests/e2e',
  timeout: 30_000,
  expect: {
    timeout: 5_000,
  },
  fullyParallel: false,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: 'http://localhost:8080',
    trace: 'on-first-retry',
    screenshot: 'only-on-failure',
  },
  projects: [
    {
      name: 'chromium',
      use: { browserName: 'chromium' },
    },
  ],
  webServer: {
    command: 'wp-env start',
    url: 'http://localhost:8080',
    reuseExistingServer: !process.env.CI,
  },
});