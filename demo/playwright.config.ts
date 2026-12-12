import { defineConfig } from '@playwright/test';

// Browser checks of the built demo (dist/) against the TYPO3 site of `ddev init-typo3`.
// The origin must be one the forms of the site allow: http://localhost:4321.
export default defineConfig({
  testDir: './tests',
  testMatch: '*.browser.ts',
  workers: 1,
  use: {
    baseURL: 'http://localhost:4321',
    browserName: 'chromium',
    // DDEV serves TYPO3 with a mkcert certificate in CI.
    ignoreHTTPSErrors: true,
  },
  webServer: {
    command: 'node dist/server/entry.mjs',
    env: { HOST: 'localhost', PORT: '4321' },
    url: 'http://localhost:4321/form-probes',
    reuseExistingServer: false,
  },
});
