import { defineConfig } from '@playwright/test'

// Tests the built site in the Chrome that is already installed, so there is no
// browser download. Run `npm run build` first.
export default defineConfig({
  testDir: './e2e',
  forbidOnly: !!process.env.CI,
  use: {
    baseURL: 'http://localhost:4173',
    channel: 'chrome',
  },
  webServer: {
    command: 'npm run preview -- --port 4173 --strictPort',
    url: 'http://localhost:4173',
  },
})
