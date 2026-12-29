import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig, devices } from '@playwright/test';

const evidence = process.env.INTAKE_EVIDENCE_DIR ?? fileURLToPath(new URL('../../impl_docs/phase-5/evidence/', import.meta.url));
export default defineConfig({
  outputDir: resolve(evidence, 'test-browser-artifacts'),
  testDir: '.', testMatch: '*.spec.js', fullyParallel: false, workers: 1, retries: 0,
  timeout: 45000,
  reporter: [['list'], ['json', { outputFile: `${evidence}/test-browser-results.json` }],
    ['html', { outputFolder: `${evidence}/test-browser-report`, open: 'never' }]],
  use: { baseURL: process.env.INTAKE_FRONTEND_URL ?? 'http://127.0.0.1:5175', trace: 'retain-on-failure', screenshot: 'only-on-failure' },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
});
