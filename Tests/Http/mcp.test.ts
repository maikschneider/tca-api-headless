// The MCP endpoint of the DDEV site over Streamable HTTP, like an agent would
// call it: with the TypeScript SDK's modern client (2026-07-28), its
// negotiating client and the legacy client of SDK 1 (initialize handshake).
// Skipped unless MCP_URL is set, as in CI's MCP job.
//
//   MCP_URL           endpoint of the default language of site "main" (HTTPS)
//   MCP_INSECURE_URL  the same endpoint over plain HTTP
//   MCP_PREVIEW_KEY   EXT:api_key key of an administrator with the read and
//                     preview scopes of headless_pages, headless_markdown and
//                     headless_navigation
//   FE_SESSION        frontend session cookie value of the fixture user "member"
//   SEARCH_INDEXED    1 when `ddev index-search` filled the index
import { afterAll, beforeAll, describe, expect, test } from 'bun:test';
import { Client as ModernClient, StreamableHTTPClientTransport as ModernTransport } from '@modelcontextprotocol/client';
import { Client as LegacyClient } from '@modelcontextprotocol/sdk/client/index.js';
import { StreamableHTTPClientTransport as LegacyTransport } from '@modelcontextprotocol/sdk/client/streamableHttp.js';

const endpoint = process.env.MCP_URL ?? '';
const insecureEndpoint = process.env.MCP_INSECURE_URL ?? '';
const previewKey = process.env.MCP_PREVIEW_KEY ?? '';
const frontendSession = process.env.FE_SESSION ?? '';

type Json = Record<string, any>;

interface Agent {
  callTool(params: { name: string; arguments?: Json }): Promise<unknown>;
  listTools(): Promise<{ tools: Json[] }>;
  getServerVersion(): { name: string } | undefined;
  getInstructions(): string | undefined;
  close(): Promise<void>;
}

const clients: Record<string, (url: string, headers: Record<string, string>) => Promise<Agent>> = {
  modern: async (url, headers) => {
    const client = new ModernClient({ name: 'http-test', version: '0.0.0' }, { versionNegotiation: { mode: { pin: '2026-07-28' } } });
    await client.connect(new ModernTransport(new URL(url), { requestInit: { headers } }));
    expect(client.getProtocolEra()).toBe('modern');

    return client as unknown as Agent;
  },
  negotiating: async (url, headers) => {
    const client = new ModernClient({ name: 'http-test', version: '0.0.0' }, { versionNegotiation: { mode: 'auto' } });
    await client.connect(new ModernTransport(new URL(url), { requestInit: { headers } }));
    expect(client.getNegotiatedProtocolVersion()).toBe('2026-07-28');

    return client as unknown as Agent;
  },
  legacy: async (url, headers) => {
    const client = new LegacyClient({ name: 'http-test', version: '0.0.0' });
    await client.connect(new LegacyTransport(new URL(url), { requestInit: { headers } }));

    return client as unknown as Agent;
  },
};

async function call(agent: Agent, name: string, args: Json = {}): Promise<{ error: boolean; text: string; json: Json }> {
  const result = (await agent.callTool({ name, arguments: args })) as Json;
  const content = result.content[0];
  const text = content?.type === 'text' ? content.text : '';
  let json: Json = {};
  try {
    json = JSON.parse(text);
  } catch {
    json = {};
  }

  return { error: result.isError === true, text, json };
}

const initialize = {
  jsonrpc: '2.0',
  id: 1,
  method: 'initialize',
  params: { protocolVersion: '2025-06-18', capabilities: {}, clientInfo: { name: 'raw', version: '0' } },
};

function post(url: string, body: unknown, headers: Record<string, string> = {}): Promise<Response> {
  return fetch(url, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json, text/event-stream', ...headers },
    body: typeof body === 'string' ? body : JSON.stringify(body),
  });
}

function inLanguage(base: string): string {
  const url = new URL(endpoint);
  url.pathname = `${base}${url.pathname.slice(1)}`;

  return url.toString();
}

describe.skipIf(endpoint === '')('MCP', () => {
  for (const [era, connect] of Object.entries(clients)) {
    describe(`${era} client, anonymous`, () => {
      let agent: Agent;

      beforeAll(async () => {
        agent = await connect(endpoint, {});
      });

      afterAll(async () => {
        await agent.close();
      });

      test('gets four read-only tools', async () => {
        const { tools } = await agent.listTools();

        expect(tools.map((tool) => tool.name)).toEqual(['get_page', 'search', 'get_navigation', 'list_pages']);
        expect(tools.every((tool) => tool.annotations?.readOnlyHint === true && tool.annotations?.destructiveHint === false)).toBe(true);
        expect(agent.getServerVersion()?.name).toBe('tca-api-headless');
        expect(agent.getInstructions()).toContain('Read-only');
      });

      test('list_pages gives paths get_page reads as Markdown', async () => {
        const list = await call(agent, 'list_pages');

        expect(list.error).toBe(false);
        expect(list.json.page).toBe(1);
        const about = list.json.pages.find((page: Json) => page.path === '/about');
        expect(about.url).toEndWith('/about');
        expect(list.json.pages.map((page: Json) => page.path)).toContain('/');
        expect((await call(agent, 'get_page', { path: about.path })).text).toStartWith('# About');
      });

      test('get_page reads JSON on request, by uid and path, and reports missing pages and redirects', async () => {
        expect((await call(agent, 'get_page', { uid: 2, format: 'json' })).json).toMatchObject({ uid: 2, title: 'About' });
        expect((await call(agent, 'get_page', { path: '/about', format: 'json' })).json).toHaveProperty('regions');
        expect((await call(agent, 'get_page', { uid: 2 })).text).toStartWith('# About');
        expect(await call(agent, 'get_page', { path: '/old-about' })).toMatchObject({ error: false, text: expect.stringMatching(/^Redirect: https?:\/\/.+\/about$/) });
        expect(await call(agent, 'get_page', { path: '/old-about', format: 'json' })).toMatchObject({ error: false, json: { redirect: { statusCode: 301 } } });
        expect(await call(agent, 'get_page', { path: '/missing' })).toMatchObject({ error: true, text: 'No page at "/missing".' });
        expect(await call(agent, 'get_page', { uid: 999999 })).toMatchObject({ error: true, text: expect.stringContaining('answered 404') });
        expect(await call(agent, 'get_page', {})).toMatchObject({ error: true, text: 'Pass either "path" or "uid".' });
      });

      test('get_navigation starts at the site root', async () => {
        const root = await call(agent, 'get_navigation', { depth: 1 });

        expect(root.error).toBe(false);
        expect(root.json.uid).toBe(1);
        expect(root.json.children.map((child: Json) => child.uid)).toContain(2);
        expect((await call(agent, 'get_navigation', { uid: 70, depth: 1 })).json.uid).toBe(70);
      });

      test('search finds indexed pages', async () => {
        const result = await call(agent, 'search', { q: 'bicycle', itemsPerPage: 5 });

        expect(result.error).toBe(false);
        expect(result.json.words).toEqual(['bicycle']);
        if (process.env.SEARCH_INDEXED === '1') {
          expect(result.json.results.map((hit: Json) => new URL(hit.url).pathname)).toContain('/products/bicycles');
        }
        expect(await call(agent, 'search', { q: 'bicycle', itemsPerPage: 51 })).toMatchObject({ error: true, text: '"itemsPerPage" must be an integer from 1 to 50.' });
      });

      test('never sees member pages, not even with a frontend session cookie', async () => {
        const memberPage = '/products/member-deals';
        const withSession = await connect(endpoint, frontendSession === '' ? {} : { Cookie: `fe_typo_user=${frontendSession}` });
        for (const client of [agent, withSession]) {
          expect(await call(client, 'get_page', { path: memberPage })).toMatchObject({ error: true, text: `No page at "${memberPage}".` });
        }
        await withSession.close();
      });

      test('never sees unpublished pages', async () => {
        expect(await call(agent, 'get_page', { path: '/access/hidden-section/page' })).toMatchObject({ error: true, text: 'No page at "/access/hidden-section/page".' });
        expect(await call(agent, 'get_page', { uid: 406, format: 'json' })).toMatchObject({ error: true, text: expect.stringContaining('answered 404') });
        expect((await call(agent, 'get_navigation', { uid: 400 })).json.children.map((child: Json) => child.uid)).not.toContain(406);
      });
    });

    describe.skipIf(previewKey === '')(`${era} client with an API key`, () => {
      let agent: Agent;

      beforeAll(async () => {
        agent = await connect(endpoint, { Authorization: `Bearer ${previewKey}` });
      });

      afterAll(async () => {
        await agent.close();
      });

      test('previews hidden pages and navigation entries', async () => {
        expect(await call(agent, 'get_page', { path: '/access/hidden-section/page' })).toMatchObject({ error: false, text: expect.stringMatching(/^# Hidden section page/) });
        const json = await call(agent, 'get_page', { path: '/access/hidden-section/page', format: 'json' });
        expect([json.json.uid, json.json.previewState.versionState]).toEqual([407, 'live']);
        expect((await call(agent, 'get_page', { uid: 406, format: 'json' })).json.previewState.hidden).toBe(true);
        expect((await call(agent, 'get_navigation', { uid: 400 })).json.children.map((child: Json) => child.uid)).toContain(406);
      });

      test('keeps search and the page list anonymous', async () => {
        expect((await call(agent, 'search', { q: 'bicycle' })).error).toBe(false);
        const list = await call(agent, 'list_pages');
        expect(list.error).toBe(false);
        expect(list.json.pages.map((page: Json) => page.path)).not.toContain('/access/hidden-section/page');
      });

      test('reports an invalid key as tool error', async () => {
        const invalid = await connect(endpoint, { Authorization: 'Bearer t3key_invalidinvalidinvalidinvalidinvalidinvali' });

        expect(await call(invalid, 'get_page', { uid: 406 })).toMatchObject({ error: true, text: 'The site answered 401: Invalid API key' });
        expect((await call(invalid, 'list_pages')).error).toBe(false);
        await invalid.close();
      });
    });
  }

  test('every enabled language has its own endpoint', async () => {
    const agent = await clients.modern(inLanguage('/de/'), {});

    expect(agent.getInstructions()).toContain('German');
    expect((await call(agent, 'get_page', { path: '/' })).text).toStartWith('# Start');
    await agent.close();
  });

  describe('HTTP', () => {
    test('answers JSON without a session, not indexable and not cacheable', async () => {
      const response = await post(endpoint, initialize);

      expect(response.status).toBe(200);
      expect(response.headers.get('content-type')).toStartWith('application/json');
      expect(response.headers.get('x-robots-tag')).toBe('noindex, nofollow');
      expect(response.headers.get('cache-control')).toBe('no-store');
      expect(response.headers.has('mcp-session-id')).toBe(false);
      expect((await response.json()).result.serverInfo.name).toBe('tca-api-headless');
    });

    test('has no stream to open and no session to end', async () => {
      expect((await fetch(endpoint, { headers: { Accept: 'text/event-stream' } })).status).toBe(405);
      expect((await fetch(endpoint, { method: 'DELETE' })).status).toBe(405);
    });

    test('answers the CORS preflight of an allowed browser origin only', async () => {
      const preflight = (origin: string) =>
        fetch(endpoint, {
          method: 'OPTIONS',
          headers: { Origin: origin, 'Access-Control-Request-Method': 'POST', 'Access-Control-Request-Headers': 'content-type, mcp-protocol-version' },
        });
      const allowed = await preflight('http://localhost:6274');

      expect(allowed.status).toBe(204);
      expect(allowed.headers.get('access-control-allow-origin')).toBe('http://localhost:6274');
      expect(allowed.headers.get('access-control-allow-headers')).toContain('MCP-Protocol-Version');
      expect((await preflight('https://evil.example')).headers.has('access-control-allow-origin')).toBe(false);
      expect((await post(endpoint, initialize, { Origin: 'https://evil.example' })).status).toBe(403);
      expect((await post(endpoint, initialize, { Origin: 'http://localhost:6274' })).status).toBe(200);
    });

    test('rejects bodies over 64 KiB', async () => {
      const response = await post(endpoint, { ...initialize, params: { ...initialize.params, padding: 'x'.repeat(70_000) } });

      expect(response.status).toBe(413);
    });

    test.skipIf(insecureEndpoint === '')('serves plain HTTP anonymously but refuses Bearer credentials there', async () => {
      expect((await post(insecureEndpoint, initialize)).status).toBe(200);

      const response = await post(insecureEndpoint, initialize, { Authorization: 'Bearer t3key_anything' });
      expect(response.status).toBe(403);
      expect((await response.json()).error.message).toBe('Bearer credentials are accepted over HTTPS only.');
    });
  });
});
