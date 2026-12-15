// Measured budgets of the pinned pages of the site "performance" against the
// DDEV site: pages 9001, 9002 and 9003 with 1, 10 and 50 sections (see
// Tests/Functional/Performance/PageBudgetTest.php), its navigation and the
// budget forms with 1 and 50 content elements:
//
//   cold     first request after `typo3 cache:flush --group pages`
//   warm     median of the next requests (cache hits, forms are never cached)
//   preview  median of preview requests of an administrator (never cached)
//   memory   peak memory of the request, public/index.php run by the PHP CLI
//            of the web container with OPcache
//
// Prints the measurements as a Markdown table for Documentation/Performance.
//
//   PERFORMANCE_CHECKS  "1": runs the checks (needs ddev)
//   TYPO3_BASE_URL, BE_SESSION  as in api.test.ts
import { describe, expect, test } from 'bun:test';

const base = (process.env.TYPO3_BASE_URL ?? 'http://tca-api-headless.ddev.site').replace(/\/$/, '');
const runs = 10;

/** Generous ceilings: they catch a regression by an order of magnitude, not a slow runner. */
const budget = {
  coldMs: 3000,
  warmMs: 250,
  previewMs: 2000,
  memoryBytes: 32 * 1024 * 1024,
};

interface Target {
  name: string;
  path: string;
  cached: boolean;
  preview: boolean;
}

const targets: Target[] = [
  { name: 'Page, 1 section', path: '/performance/_api/headless_pages/9001', cached: true, preview: true },
  { name: 'Page, 10 sections', path: '/performance/_api/headless_pages/9002', cached: true, preview: true },
  { name: 'Page, 50 sections', path: '/performance/_api/headless_pages/9003', cached: true, preview: true },
  { name: 'Navigation', path: '/performance/_api/headless_navigation/9000', cached: true, preview: false },
  { name: 'Form, 1 content element', path: '/performance/_api/headless_forms/92001', cached: false, preview: false },
  { name: 'Form, 50 content elements', path: '/performance/_api/headless_forms/92050', cached: false, preview: false },
];

function ddev(...command: string[]): string {
  const result = Bun.spawnSync(['ddev', ...command]);
  if (result.exitCode !== 0) {
    throw new Error(`ddev ${command.join(' ')}: ${result.stderr.toString()}`);
  }

  return result.stdout.toString() + result.stderr.toString();
}

/** The peak memory of the request in the PHP CLI of the web container. */
function peakMemory(path: string): number {
  const url = new URL(base + path);
  const output = ddev(
    'exec',
    'env',
    'REQUEST_METHOD=GET',
    `HTTP_HOST=${url.host}`,
    `REQUEST_URI=${url.pathname}`,
    `HTTPS=${url.protocol === 'https:' ? 'on' : 'off'}`,
    'SCRIPT_NAME=/index.php',
    'SCRIPT_FILENAME=/var/www/html/public/index.php',
    'php',
    '-d',
    'opcache.enable_cli=1',
    '-d',
    'auto_prepend_file=/var/www/html/Tests/Http/peak-memory.php',
    'public/index.php',
  );
  const match = output.match(/peak_memory=(\d+)/);
  if (match === null) {
    throw new Error(`No peak memory in: ${output.slice(-500)}`);
  }

  return Number(match[1]);
}

async function timed(path: string, headers: Record<string, string> = {}) {
  const start = performance.now();
  const response = await fetch(base + path, { headers });
  const body = await response.arrayBuffer();

  return { ms: performance.now() - start, status: response.status, cache: response.headers.get('x-tca-api-cache'), bytes: body.byteLength };
}

const median = (values: number[]) => values.toSorted((a, b) => a - b)[Math.floor(values.length / 2)];

describe.skipIf(process.env.PERFORMANCE_CHECKS !== '1')('performance budgets', () => {
  test('pages, navigation and forms stay within their budgets', async () => {
    const preview = { Cookie: `be_typo_user=${process.env.BE_SESSION ?? ''}`, 'X-TCA-API-Preview': '1' };
    const rows: string[] = [];
    // The first request after a deployment compiles and caches code: not part of any measurement.
    await fetch(`${base}/performance/_api/headless_pages/9000`);
    for (const target of targets) {
      ddev('exec', 'vendor/bin/typo3', 'cache:flush', '--group', 'pages');
      const coldMemory = peakMemory(target.path);
      ddev('exec', 'vendor/bin/typo3', 'cache:flush', '--group', 'pages');
      const cold = await timed(target.path);
      const warm = [];
      for (let i = 0; i < runs; i++) {
        warm.push(await timed(target.path));
      }
      const warmMemory = peakMemory(target.path);
      const previews = [];
      for (let i = 0; target.preview && i < runs; i++) {
        previews.push(await timed(target.path, preview));
      }

      expect([cold.status, cold.cache]).toEqual([200, target.cached ? 'MISS' : null]);
      expect(warm.map((run) => [run.status, run.cache])).toEqual(warm.map(() => [200, target.cached ? 'HIT' : null]));
      expect(previews.map((run) => run.status)).toEqual(previews.map(() => 200));
      expect(cold.ms).toBeLessThan(budget.coldMs);
      expect(median(warm.map((run) => run.ms))).toBeLessThan(target.cached ? budget.warmMs : budget.coldMs);
      if (previews.length > 0) {
        expect(median(previews.map((run) => run.ms))).toBeLessThan(budget.previewMs);
      }
      expect(Math.max(coldMemory, warmMemory)).toBeLessThan(budget.memoryBytes);

      const ms = (value: number) => `${Math.round(value)} ms`;
      const mb = (value: number) => `${(value / 1024 / 1024).toFixed(1)} MB`;
      rows.push(
        `| ${target.name} | ${(cold.bytes / 1024).toFixed(1)} KB | ${ms(cold.ms)} | ${ms(median(warm.map((run) => run.ms)))} | ${previews.length > 0 ? ms(median(previews.map((run) => run.ms))) : '–'} | ${mb(coldMemory)} | ${mb(warmMemory)} |`,
      );
    }
    console.log(['| Request | Payload | Cold | Warm | Preview | Memory cold | Memory warm |', '|---|---|---|---|---|---|---|', ...rows].join('\n'));
  }, 300_000);
});
