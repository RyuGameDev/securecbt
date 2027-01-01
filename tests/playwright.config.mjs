import { defineConfig } from '@playwright/test'
import { baseURL } from './e2e/environment.mjs'

export default defineConfig({
  outputDir: process.env.CBT_REPORT ? process.env.CBT_REPORT+'/results-'+(process.env.CBT_SUITE || 'e2e') : './test-results',
  testDir: './e2e', workers: 1, retries: 0, fullyParallel: false, timeout: 180_000,
  use: { baseURL, browserName: 'chromium', viewport: {width:1366, height:850}, locale: 'id-ID', timezoneId: 'Asia/Jakarta',
    screenshot: 'off', trace: 'off', video: 'off', actionTimeout: 12_000, navigationTimeout: 20_000 },
  reporter: [['list']], expect: {timeout: 12_000}
})
