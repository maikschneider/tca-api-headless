import { defineConfig } from '@playwright/test';

// Browser checks of the built demo (dist/) against the TYPO3 site of `ddev init-typo3`.
// The origin must be one the forms of the site allow: http://localhost:4321.
// The browser reaches TYPO3 through the fault proxy of tests/fault-proxy.ts.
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
  webServer: [
    {
      command: 'node tests/fault-proxy.ts',
      env: { HOST: 'localhost', PORT: '4380' },
      url: 'http://localhost:4380/__faults',
      reuseExistingServer: false,
    },
    {
      command: 'node dist/server/entry.mjs',
      env: { HOST: 'localhost', PORT: '4321', TYPO3_PUBLIC_URL: 'http://localhost:4380' },
      url: 'http://localhost:4321/form-probes',
      reuseExistingServer: false,
    },
  ],
});
