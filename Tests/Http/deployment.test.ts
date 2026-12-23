// The production profile of Documentation/Deployment against the DDEV site:
//
//   PROXY_URL        nginx with Documentation/Deployment/nginx.conf in front of
//                    the site, on the host of the site (e.g. https://tca-api-headless.ddev.site:8443)
//   RECOVERY_CHECKS  "1": simulates a crashed worker in the database, lets the
//                    health command report it and the scheduled clean-up
//                    recover it (needs ddev)
//   TYPO3_BASE_URL, FE_SESSION, BE_SESSION  as in api.test.ts
//
// Without them, the checks are skipped.
import { afterAll, describe, expect, test } from 'bun:test';
import { assertContract, base, type Json, writeRecords } from './contract';

const proxy = (process.env.PROXY_URL ?? '').replace(/\/$/, '');
const demoOrigin = 'http://localhost:4321';

afterAll(() => writeRecords('deployment'));

/** The body of an answer of TYPO3, checked against the contract of its site. */
async function checked(response: Response, method: string): Promise<Json> {
  const body = await response.json();
  assertContract(response.url, method, response.status, response.headers.get('content-type') ?? '', body);

  return body;
}

describe.skipIf(proxy === '')('reverse proxy recipe', () => {
  /** A request through the proxy; bodies of TYPO3 (not the proxy's own answers) are checked against the contract. */
  async function viaProxy(path: string, init: RequestInit & { headers?: Record<string, string> } = {}) {
    const response = await fetch(proxy + path, init);
    const text = await response.text();
    const type = response.headers.get('content-type') ?? '';
    if (/json/.test(type)) {
      assertContract(response.url, (init.method ?? 'get').toLowerCase(), response.status, type, JSON.parse(text));
    }

    return { response, cache: response.headers.get('x-cache-status'), text };
  }

  test('caches public responses and serves them like the site', async () => {
    const path = `/_api/headless_pages?path=%2F&proxy=${crypto.randomUUID()}`;
    const first = await viaProxy(path);
    const second = await viaProxy(path);

    expect([first.response.status, first.cache, second.cache]).toEqual([200, 'MISS', 'HIT']);
    expect(second.text).toBe(first.text);
    expect(second.text).toBe(await (await fetch(base + path)).text());
  });

  test('keeps the crawler headers of an answer, also from the cache', async () => {
    const path = `/_api/headless_pages?path=%2F&proxy=${crypto.randomUUID()}`;
    const answers = [await viaProxy(path), await viaProxy(path)];
    expect(answers.map(({ cache }) => cache)).toEqual(['MISS', 'HIT']);
    for (const { response } of answers) {
      expect(response.headers.get('x-robots-tag')).toBe('noindex, nofollow');
      expect(response.headers.get('link')).toMatch(/\/_api\/openapi\.json>; rel="service-desc".*\/_api\/headless_llms>; rel="describedby"/);
    }
  });

  test('keeps the language of language bases and X-Locale apart', async () => {
    const path = `/de/_api/headless_pages/1?proxy=${crypto.randomUUID()}`;
    await viaProxy(path);
    const german = await viaProxy(path);
    const french = await viaProxy(path, { headers: { 'X-Locale': '2' } });

    expect(german.cache).toBe('HIT');
    expect(german.response.headers.get('content-language')).toBe('de-DE');
    expect(french.cache).toBe('MISS');
    expect(french.response.headers.get('content-language')).not.toBe('de-DE');
  });

  test('never serves a cached response to a member or caches theirs', async () => {
    expect(process.env.FE_SESSION ?? '').not.toBe('');
    const path = `/_api/headless_navigation/400?proxy=${crypto.randomUUID()}`;
    const children = (text: string) => JSON.parse(text).children.map((child: Json) => child.uid);
    await viaProxy(path);
    const anonymous = await viaProxy(path);
    const member = await viaProxy(path, { headers: { Cookie: `fe_typo_user=${process.env.FE_SESSION}` } });

    expect(anonymous.cache).toBe('HIT');
    expect(children(anonymous.text)).not.toContain(401);
    expect(member.cache).toBe('BYPASS');
    expect(member.response.headers.get('cache-control')).toBe('private, no-store');
    expect(children(member.text)).toContain(401);
    expect((await viaProxy(path)).text).toBe(anonymous.text);
  });

  test('never serves a cached response to a preview', async () => {
    expect(process.env.BE_SESSION ?? '').not.toBe('');
    const path = `/_api/headless_navigation/400?proxy=${crypto.randomUUID()}`;
    await viaProxy(path);
    const preview = await viaProxy(path, { headers: { Cookie: `be_typo_user=${process.env.BE_SESSION}`, 'X-TCA-API-Preview': '1' } });

    expect(preview.cache).toBe('BYPASS');
    // TYPO3 13 replaces the Cache-Control of responses to a backend session.
    expect(preview.response.headers.get('cache-control')).toMatch(/\bno-store\b/);
    expect(JSON.parse(preview.text).children.map((child: Json) => child.uid)).toContain(406);
  });

  test('never caches forms, sessions and search results', async () => {
    for (const path of ['/_api/headless_forms/1600', '/_api/headless_session', '/_api/headless_search?q=bicycle']) {
      const first = await viaProxy(path);
      const second = await viaProxy(path);
      expect([path, first.response.status]).toEqual([path, 200]);
      expect(second.cache).not.toBe('HIT');
      expect(second.response.headers.get('cache-control')).toMatch(/\bno-store\b/);
      if (path.startsWith('/_api/headless_forms/')) {
        expect(JSON.parse(second.text).state).not.toBe(JSON.parse(first.text).state);
      }
    }
  });

  test('limits submissions per client', async () => {
    const statuses: number[] = [];
    for (let attempt = 0; attempt < 15; attempt++) {
      const { response } = await viaProxy('/_api/headless_forms', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Origin: demoOrigin },
        body: '{}',
      });
      statuses.push(response.status);
    }

    expect(statuses[0]).toBe(400);
    expect(statuses.slice(-3)).toEqual([429, 429, 429]);
  });
});

describe.skipIf(process.env.RECOVERY_CHECKS !== '1')('recovery through the scheduled clean-up', () => {
  function ddev(...command: string[]): string {
    const result = Bun.spawnSync(['ddev', ...command]);
    expect(result.exitCode, result.stderr.toString()).toBe(0);

    return result.stdout.toString().trim();
  }

  const sql = (statement: string) => ddev('mysql', '-N', '-e', statement);
  const cleanUp = () => ddev('exec', 'vendor/bin/typo3', 'tca-api-headless:forms:clean-up');
  const health = () => {
    const result = Bun.spawnSync(['ddev', 'exec', 'vendor/bin/typo3', 'tca-api-headless:forms:health']);

    return { exitCode: result.exitCode, output: result.stdout.toString() };
  };

  async function resume(state: string) {
    const response = await fetch(`${base}/_api/headless_forms`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ protocolVersion: 1, form: 1600, state, intent: 'resume' }),
    });

    return { status: response.status, body: await checked(response, 'post') };
  }

  test('ends the run of a crashed worker as failed and deletes it once expired', async () => {
    const begun = await checked(await fetch(`${base}/_api/headless_forms/1600`), 'get');
    const handle = new Bun.CryptoHasher('sha256').update(begun.state).digest('hex');
    const row = `FROM tx_tcaapiheadless_form_interaction WHERE handle = '${handle}'`;

    // A worker that claimed the run, saved a record and died: its lease ran out.
    sql(`UPDATE tx_tcaapiheadless_form_interaction SET status = 'processing', request_id = 'crashed-worker', fingerprint = REPEAT('0', 64), owner = 'crashed-worker', lease_until = UNIX_TIMESTAMP() - 1, deadline = UNIX_TIMESTAMP() + 60, effects = '["SaveToDatabase"]' WHERE handle = '${handle}'`);
    expect((await resume(begun.state)).status).toBe(202);

    const unhealthy = health();
    expect(unhealthy.exitCode).toBe(1);
    expect(unhealthy.output).toMatch(/^orphaned: [1-9]\d*$/m);
    expect(unhealthy.output).toMatch(/^FAILED: orphaned [1-9]\d* is above 0$/m);
    expect(unhealthy.output).not.toContain(begun.state);
    expect(unhealthy.output).not.toContain('crashed-worker');

    expect(cleanUp()).toMatch(/^[1-9]\d* abandoned submission\(s\) ended, \d+ expired interaction\(s\) deleted, \d+ orphaned upload folder\(s\) deleted\.$/);
    expect(health()).toEqual({ exitCode: 0, output: expect.stringMatching(/^orphaned: 0$/m) });
    const failed = await resume(begun.state);
    expect([failed.status, failed.body.status, failed.body.code, failed.body.outcome, failed.body.requestId]).toEqual([500, 'failed', 'processing_orphaned', 'partial', 'crashed-worker']);

    sql(`UPDATE tx_tcaapiheadless_form_interaction SET expires = UNIX_TIMESTAMP() - 1 WHERE handle = '${handle}'`);
    expect(cleanUp()).toMatch(/, [1-9]\d* expired interaction\(s\) deleted/);
    expect(sql(`SELECT COUNT(*) ${row}`)).toBe('0');
    expect((await resume(begun.state)).body.code).toBe('interaction_expired');
  }, 60_000);
});
