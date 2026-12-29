import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig, devices } from '@playwright/test';

const evidence = fileURLToPath(new URL('../../impl_docs/phase-2/evidence/', import.meta.url));

export default defineConfig({
  outputDir: resolve(evidence, 'test-browser-artifacts'),
  testDir: '.',
  testMatch: '*.spec.js',
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list'], ['html', { outputFolder: resolve(evidence, 'test-browser-report'), open: 'never' }]],
  use: {
    baseURL: process.env.FRONTEND_URL ?? 'http://127.0.0.1:5173',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
