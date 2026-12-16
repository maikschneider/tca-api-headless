import { afterEach, describe, expect, test } from 'bun:test';
import { assertPublic, record } from '../../src/lib/recorder';

const original = { fetch: globalThis.fetch, api: process.env.WEBSITE_API };

afterEach(() => {
  globalThis.fetch = original.fetch;
  if (original.api === undefined) delete process.env.WEBSITE_API;
  else process.env.WEBSITE_API = original.api;
});

describe('static build', () => {
  // The answers TYPO3 sends a logged-in frontend user, a preview and a form.
  test('refuses private answers and sessions', () => {
    for (const cacheControl of ['private, no-store', 'no-cache, no-store', 'no-store', 'Private', 'private="Set-Cookie", max-age=60']) {
      expect(() => assertPublic(new Response('{}', { headers: { 'Cache-Control': cacheControl } }), 'https://cms.test/x')).toThrow('not public');
    }
    expect(() => assertPublic(new Response('{}', { headers: { 'Set-Cookie': 'fe_typo_user=abc; path=/' } }), 'https://cms.test/x')).toThrow('not public (Set-Cookie)');
  });

  test('keeps anonymous answers', () => {
    for (const headers of [{}, { 'Cache-Control': 'public, max-age=60' }, { 'Cache-Control': 'max-age=0' }, { 'Cache-Control': 'public, x-private=1, x-no-store' }] as Record<string, string>[]) {
      expect(() => assertPublic(new Response('{}', { headers }), 'https://cms.test/x')).not.toThrow();
    }
  });

  test('records without credentials, and nothing from a private answer', async () => {
    delete process.env.WEBSITE_API;
    const sent: { headers: Headers; credentials?: RequestCredentials }[] = [];
    globalThis.fetch = (async (_: string | URL | Request, init?: RequestInit) => {
      sent.push({ headers: new Headers(init?.headers), credentials: init?.credentials });
      return new Response('{"uid": 1}', { headers: { 'Cache-Control': 'private, no-store' } });
    }) as typeof fetch;

    await expect(record('website', 'en', '_api/headless_pages/999999')).rejects.toThrow('not public (Cache-Control: private, no-store)');
    expect(sent).toHaveLength(1);
    expect([...sent[0].headers.keys()]).toEqual(['accept']);
    expect(sent[0].credentials).toBeUndefined();
  });
});
