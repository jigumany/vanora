import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: './e2e', workers: 1, timeout: 300_000,
  expect: { timeout: 120_000 },
  use: { baseURL: 'http://localhost:3000', headless: true, actionTimeout: 30_000, navigationTimeout: 60_000 },
  reporter: [['list', { printSteps: true }]],
});
