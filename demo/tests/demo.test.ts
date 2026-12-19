// Renders the built demo (dist/) against the TYPO3 site of `ddev init-typo3`.
//
//   TYPO3_BASE_URL  TYPO3 site (default http://tca-api-headless.ddev.site)
//   FE_SESSION      value of a frontend session cookie of the fixture user
//                   "member": ddev fe-session member
//   BE_SESSION      value of a backend session cookie of an administrator:
//                   ddev be-session admin
import { afterAll, beforeAll, describe, expect, test } from 'bun:test';
import type { Subprocess } from 'bun';
import { demoHref, fetchWithRetries, jsonLd, typo3Origin, typo3PublicOrigin } from '../src/lib/api';

const port = 4399;
const demo = `http://127.0.0.1:${port}`;
const session = process.env.FE_SESSION ?? '';
const backendSession = process.env.BE_SESSION ?? '';
const servers: Subprocess[] = [];

// Starts a server of the demo directory and waits until the URL answers.
async function start(command: string[], env: Record<string, string>, url: string): Promise<void> {
  servers.push(Bun.spawn(command, {
    cwd: `${import.meta.dir}/..`,
    env: { ...process.env, ...env },
    stdout: 'inherit',
    stderr: 'inherit',
  }));
  for (let attempt = 0; attempt < 50; attempt++) {
    try {
      await fetch(url);
      return;
    } catch {
      await Bun.sleep(100);
    }
  }
  throw new Error(`${command.join(' ')} did not start`);
}

beforeAll(async () => {
  await start(['node', 'dist/server/entry.mjs'], { HOST: '127.0.0.1', PORT: String(port) }, demo);
});

afterAll(() => {
  servers.forEach((server) => server.kill());
});

async function render(path: string, withSession = false): Promise<{ status: number; html: string; cacheControl: string | null }> {
  const response = await fetch(demo + path, { headers: withSession ? { Cookie: `fe_typo_user=${session}` } : {} });

  return { status: response.status, html: await response.text(), cacheControl: response.headers.get('cache-control') };
}

describe('public pages', () => {
  test('renders the home page and a subpage with the menu in English', async () => {
    const home = await render('/');
    expect(home.status).toBe(200);
    expect(home.html).toContain('<html lang="en">');
    // The language switcher lists the languages of the site's bootstrap the demo serves.
    expect(home.html).toContain('<nav aria-label="Language"><a href="/" aria-current="true">English</a><a href="/de/">Deutsch</a><a href="/fr/">Français</a><a href="/es/">Español</a><a href="/it/">Italiano</a></nav>');
    expect(home.html).toContain('<h1>Home</h1>');
    expect(home.html).toContain('<a href="/about">About us</a>');
    expect(home.html).toContain('<table>');
    expect(home.html).not.toContain('Members area');
    expect(home.html).toContain(`<a href="${typo3Origin}/fileadmin/brochure.pdf">the brochure</a>`);
    expect(home.html).toContain('<h2><a href="/about" target="_blank" title="About us">Just a header</a></h2>');
    expect(home.html).toContain('<a href="https://example.org/article" target="_blank" title="Opens in a new window">the article</a>');
    // Code blocks keep their whitespace and language, and their text stays text.
    expect(home.html).toContain('<pre><code class="language-yaml">tca_api_headless:\n    enabled: true</code></pre>');
    expect(home.html).toContain('<pre><code>if (a &amp;&amp; b) {\n    run();\n}</code></pre>');
    // Tables keep their header row and column, spans, marks and safe links.
    expect(home.html).toContain(
      '<table><caption>Formulas</caption><thead><tr><th>Element</th><th>Formula</th></tr></thead>'
        + '<tbody><tr><th>Water</th><td>H<sub>2</sub>O, see <a href="/about">About</a> and more</td></tr>'
        + '<tr><td colspan="2">E = mc<sup>2</sup></td></tr></tbody></table>',
    );

    const about = await render('/about');
    expect(about.status).toBe(200);
    expect(about.html).toContain('<h1>About</h1>');
    expect(about.html).toContain('<a href="/about" aria-current="page">About us</a>');

    const child = await render('/section/child');
    expect(child.html).toContain('<a href="/section" aria-current="true">Section</a>');
    expect(child.html).toContain('<a href="/section/child" aria-current="page">Section child</a>');
    expect(child.html).toContain('<a href="/about">About us</a>');
  });

  test('renders the home page and a subpage with the menu in German', async () => {
    const home = await render('/de/');
    expect(home.status).toBe(200);
    expect(home.html).toContain('<html lang="de">');
    expect(home.html).toContain('<h1>Start</h1>');
    expect(home.html).toContain('<a href="/de/ueber-uns">Über uns</a>');
    expect(home.html).toContain('<a href="/de/ueber-uns" title="Über uns">Über uns</a>.');
    expect(home.html).toContain('<h2><a href="/de/ueber-uns">Nur eine Überschrift</a></h2>');

    const about = await render('/de/ueber-uns');
    expect(about.status).toBe(200);
    expect(about.html).toContain('<h1>Über uns</h1>');
  });

  test('may be cached by shared caches until a visitor has a session', async () => {
    expect((await render('/')).cacheControl).toBe('public, max-age=60');
    expect((await render('/', true)).cacheControl).toBe('private, no-store');
  });

  test('answers 404 for unknown paths, with the error page of the site', async () => {
    const missing = await render('/missing');
    expect(missing.status).toBe(404);
    expect(missing.html).toContain('<h1>Page not found</h1>');
    expect(missing.html).toContain('The page does not exist.');

    const german = await render('/de/about');
    expect(german.status).toBe(404);
    expect(german.html).toContain('<h1>Seite nicht gefunden</h1>');
  });

  test('redirects redirected paths and shortcut pages', async () => {
    const redirect = async (path: string) => {
      const response = await fetch(demo + path, { redirect: 'manual' });
      return [response.status, response.headers.get('location')];
    };

    expect(await redirect('/old-about')).toEqual([301, '/about']);
    expect(await redirect('/legacy/42')).toEqual([302, 'https://example.org/items/42']);
    expect(await redirect('/shortcuts/to-page')).toEqual([307, '/shortcuts/target']);
    expect(await redirect('/de/verknuepfungen/zur-seite')).toEqual([307, '/de/verknuepfungen/ziel']);
    // A page of another site is on the TYPO3 host here, but not a page of the demo.
    expect(await redirect('/shortcuts/to-other-site')).toEqual([307, `${typo3PublicOrigin}/other/other-page`]);
    expect((await render('/shortcuts/to-hidden')).status).toBe(404);
  });

  test('links link pages and shortcuts in the navigation where they lead', async () => {
    const { html } = await render('/shortcuts');

    expect(html).toMatch(/<a href="\/shortcuts\/target"[^>]*>To page<\/a>/);
    expect(html).toMatch(/<a href="\/shortcuts\/target"[^>]*>Chain<\/a>/);
    expect(html).toContain(`<a href="${typo3PublicOrigin}/other/other-page"`);
    expect(html).toMatch(/<span>To hidden<\/span>/);
  });

  test('renders menu content elements, leading where the navigation leads', async () => {
    const { html } = await render('/shortcuts');
    const menu = html.match(/<nav class="block menu" data-ctype="menu_subpages"[^>]*>.*?<\/nav>/s)?.[0] ?? '';

    expect(menu).toContain('<h2>Shortcut menu</h2>');
    expect(menu).toMatch(/<a href="\/shortcuts\/target"[^>]*>To page<\/a>/);
    expect(menu).toContain(`<a href="${typo3PublicOrigin}/other/other-page"`);
    expect(html).toContain('<div id="c1530">');
  });

  test('renders html as entered, textpic images, subheaders and shortcut records', async () => {
    const page = await render('/content-types');
    expect(page.status).toBe(200);
    expect(page.html).toContain('<div class="embed"><script>track()</script></div>');
    expect(page.html).toContain('<p>Picture text</p>');
    expect(page.html).toContain('og-image.png');
    expect(page.html).toContain('<p class="subheader">Below the header</p>');
    expect(page.html).toMatch(/<div class="shortcut">.*Listed fallback type.*<p>Shared<\/p>.*<\/div>/s);
  });

  test('renders video and audio as tags and online media behind a button, from the media descriptors', async () => {
    const { html } = await render('/content-types');

    expect(html).toContain(`<video controls preload="metadata"><source src="${typo3Origin}/fileadmin/tour.mp4" type="video/mp4"></video>`);
    expect(html).toContain(`<audio controls preload="metadata"><source src="${typo3Origin}/fileadmin/theme.mp3" type="audio/mpeg"></audio>`);
    // No request to a provider before the visitor loads its player.
    expect(html).not.toContain('<iframe');
    expect(html).toContain('<a href="https://www.youtube.com/watch?v=M7lc1UVf-VE">Tour on YouTube</a><button type="button" data-embed="https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?autohide=1&amp;controls=1" data-title="Tour on YouTube">Load the player of youtube</button>');
    expect(html).toContain('data-embed="https://player.vimeo.com/video/76979871?dnt=1&amp;title=0&amp;byline=0&amp;portrait=0"');
  });

  test('renders images as <picture> from the variants the API processed', async () => {
    const { html } = await render('/content-types');
    const picture = html.match(/<picture>(.*?)<\/picture>/gs)?.find((markup) => markup.includes('alt="A landscape"')) ?? '';
    const srcset = picture.match(/<source type="image\/webp" srcset="([^"]+)" sizes="[^"]+">/)?.[1] ?? '';
    const candidates = srcset.split(', ').map((candidate) => candidate.split(' '));
    const fallback = picture.match(/<img src="([^"]+)" alt="A landscape" width="2560" height="1707" loading="lazy">/)?.[1] ?? '';

    expect(candidates.map(([, width]) => width)).toEqual(['640w', '1024w', '1440w', '1920w', '2560w']);
    for (const [url, type] of [[fallback, 'image/jpeg'], ...candidates.map(([url]) => [url, 'image/webp'])]) {
      const response = await fetch(url.replaceAll('&amp;', '&'));
      expect([url.startsWith(`${typo3Origin}/fileadmin/`), response.status, response.headers.get('content-type')]).toEqual([true, 200, type]);
    }
  });

  test('renders the Twitter card tags EXT:seo renders, per language', async () => {
    const tags = (html: string) => [...html.matchAll(/<meta (?:name|property)="((?:twitter|og):[^"]+)" content="([^"]*)"/g)].map(([, name, content]) => [name, content]);
    const image = new RegExp(`^${typo3Origin}/fileadmin/\\S+\\.png$`);

    const en = tags((await render('/twitter-card')).html);
    expect(en.map(([name]) => name)).toEqual(['twitter:card', 'twitter:title', 'twitter:description', 'twitter:image', 'twitter:image:alt']);
    expect(en.slice(0, 3)).toEqual([['twitter:card', 'summary_large_image'], ['twitter:title', 'Twitter title'], ['twitter:description', 'Twitter description']]);
    expect(en[3][1]).toMatch(image);
    expect(en[4]).toEqual(['twitter:image:alt', 'Twitter image']);

    // The translation has its own fields and no twitter_card: a summary.
    const de = tags((await render('/de/twitter-karte')).html);
    expect(de.map(([name]) => name)).toEqual(['twitter:card', 'twitter:title', 'twitter:image', 'twitter:image:alt']);
    expect(de[0]).toEqual(['twitter:card', 'summary']);
    expect(de[1]).toEqual(['twitter:title', 'Twitter-Titel']);
    expect(de[3]).toEqual(['twitter:image:alt', 'Twitter-Bild']);

    // An Open Graph tag alone makes a summary card, a page with neither has no tags.
    expect(tags((await render('/open-graph-title')).html)).toEqual([['og:title', 'Open Graph title'], ['twitter:card', 'summary']]);
    expect(tags((await render('/meta-defaults')).html)).toEqual([]);
  });

  test('renders the document title of the page title providers', async () => {
    expect((await render('/meta-explicit')).html).toContain('<title>Explicit SEO title</title>');
    expect((await render('/meta-defaults')).html).toContain('<title>Meta defaults</title>');
  });
});

describe('login-protected pages', () => {
  test('are missing without a session', async () => {
    expect((await render('/access/members')).status).toBe(404);
    expect((await render('/de/zugang/mitglieder')).status).toBe(404);
    expect((await render('/access')).html).not.toContain('For members');
  });

  test('render with the session of a member in both languages, privately', async () => {
    expect(session).not.toBe('');

    const english = await render('/access/members', true);
    expect(english.status).toBe(200);
    expect(english.html).toContain('<h1>Members</h1>');
    expect(english.cacheControl).toBe('private, no-store');

    const german = await render('/de/zugang/mitglieder', true);
    expect(german.status).toBe(200);
    expect(german.html).toContain('<h1>Mitglieder</h1>');
    expect(german.html).toContain('Inhalt der Mitgliederseite');

    const access = await render('/access', true);
    expect(access.html).toContain('For members');
    expect(access.html).toContain('alt="Members image"');
    expect(access.html).toContain('<a href="/access/members">Members</a>');
  });
});

describe('previews', () => {
  test('render a hidden page for an editor with a backend session, privately', async () => {
    expect((await render('/access/hidden-section/page')).status).toBe(404);
    expect(backendSession).not.toBe('');

    const response = await fetch(demo + '/access/hidden-section/page', { headers: { Cookie: `be_typo_user=${backendSession}` } });
    expect(response.status).toBe(200);
    expect(await response.text()).toContain('<h1>Hidden section page</h1>');
    expect(response.headers.get('cache-control')).toBe('private, no-store');
  });

  test('fall back to the live page for a session that may not preview', async () => {
    const headers = { Cookie: 'be_typo_user=expired' };

    expect((await fetch(demo + '/about', { headers })).status).toBe(200);
    expect((await fetch(demo + '/access/hidden-section/page', { headers })).status).toBe(404);
  });
});

describe('retries', () => {
  // A second demo, whose TYPO3 is behind the fault proxy of the browser checks.
  const proxy = 'http://127.0.0.1:4381';
  const flaky = 'http://127.0.0.1:4398';
  const arm = async (...faults: string[]) => expect((await fetch(`${proxy}/__faults`, { method: 'PUT', body: JSON.stringify(faults) })).status).toBe(204);
  const proxied = async () => (await (await fetch(`${proxy}/__faults`)).json()) as { faults: string[]; forwarded: { method: string; path: string }[] };

  beforeAll(async () => {
    await start(['node', 'tests/fault-proxy.ts'], { HOST: '127.0.0.1', PORT: '4381' }, `${proxy}/__faults`);
    await start(['node', 'dist/server/entry.mjs'], { HOST: '127.0.0.1', PORT: '4398', TYPO3_BASE_URL: proxy }, flaky);
  });

  test('read a page again when TYPO3 is briefly unavailable', async () => {
    await arm('read', 'read');
    const response = await fetch(`${flaky}/about`);

    expect(response.status).toBe(200);
    expect(await response.text()).toContain('<h1>About</h1>');
    const { faults, forwarded } = await proxied();
    expect(faults).toEqual([]);
    // The path lookup reached TYPO3 once, on the third attempt.
    expect(forwarded.filter(({ path }) => path === '/_api/headless_pages').length).toBe(1);
  });

  test('give up after three attempts, uncached', async () => {
    await arm('read', 'read', 'read', 'read');
    const response = await fetch(`${flaky}/about`);

    expect([response.status, response.headers.get('cache-control'), response.headers.get('retry-after')]).toEqual([503, 'no-store', '60']);
    expect(await proxied()).toEqual({ faults: ['read'], forwarded: [] });

    await arm();
    expect((await fetch(`${flaky}/about`)).status).toBe(200);
  });

  test('send everything but reads once', async () => {
    const original = globalThis.fetch;
    let sent = 0;
    globalThis.fetch = (async () => {
      sent++;
      return new Response(null, { status: 503 });
    }) as unknown as typeof fetch;
    try {
      expect((await fetchWithRetries(new Request(`${typo3Origin}/_api/headless_forms`, { method: 'POST', body: '{}' }))).status).toBe(503);
    } finally {
      globalThis.fetch = original;
    }
    expect(sent).toBe(1);
  });
});

describe('helpers', () => {
  test('keep page links in the demo and file links with TYPO3', () => {
    expect(demoHref(`${typo3Origin}/de/ueber-uns?a=1#b`)).toBe('/de/ueber-uns?a=1#b');
    expect(demoHref(`${typo3Origin}/fileadmin/manual.pdf`)).toBe(`${typo3Origin}/fileadmin/manual.pdf`);
    expect(demoHref('https://example.org/about')).toBe('https://example.org/about');
    // Never a protocol-relative path, which would lead to another host.
    expect(demoHref(`${typo3Origin}//evil.example/path`)).toBe(`${typo3Origin}//evil.example/path`);
  });

  test('JSON-LD cannot close its script element', () => {
    const name = '</script><script>alert(1)</script>';
    const json = jsonLd({ name });

    expect(json).not.toContain('<');
    expect(JSON.parse(json).name).toBe(name);
  });
});

describe('forms', () => {
  test('a cacheable page carries the form, never an interaction', async () => {
    const contact = await render('/contact');
    expect(contact.status).toBe(200);
    expect(contact.cacheControl).toBe('public, max-age=60');
    expect(contact.html).toContain(`<tca-form data-api="${typo3PublicOrigin}" data-uid="1600"></tca-form>`);
    expect(contact.html).not.toContain('"state"');
    expect(contact.html).not.toContain('honeypot');
  });
});

describe('sitemap', () => {
  /** The locations of a sitemap XML document of the demo, as paths of the demo. */
  async function locations(path: string): Promise<string[]> {
    const response = await fetch(demo + path);
    expect(response.status).toBe(200);
    expect(response.headers.get('content-type')).toBe('application/xml; charset=utf-8');
    const xml = await response.text();
    expect(xml).toContain('xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"');

    return [...xml.matchAll(/<loc>([^<]*)<\/loc>/g)].map(([, loc]) => {
      const url = new URL(loc.replaceAll('&amp;', '&'));
      return url.pathname + url.search;
    });
  }

  // Like a crawler: from the index of each language to every page it lists.
  test('the index of each language leads to its pages, each of which renders', async () => {
    for (const prefix of ['', '/de']) {
      const sitemaps = await locations(`${prefix}/sitemap.xml`);
      expect(sitemaps).toEqual([`${prefix}/sitemap.xml?sitemap=pages&page=1`]);

      const pages = await locations(sitemaps[0]);
      expect(pages).toContain(prefix === '' ? '/about' : '/de/ueber-uns');
      expect(pages).not.toContain(prefix === '' ? '/access/members' : '/de/zugang/mitglieder');
      for (const page of pages) {
        expect(page.startsWith(`${prefix}/`)).toBe(true);
        // A page that EXT:redirects redirects stays listed, like in EXT:seo.
        const rendered = await fetch(demo + page, { redirect: 'manual' });
        expect(`${page}: ${rendered.status === 307 && rendered.headers.has('location') ? 'redirect' : rendered.status}`).toBe(page === '/shortcuts/moved' ? `${page}: redirect` : `${page}: 200`);
      }
    }
    // Every page renders for real: a minute for all of them.
  }, 60_000);

  test('an unknown sitemap or language is not found', async () => {
    expect((await fetch(`${demo}/sitemap.xml?sitemap=news`)).status).toBe(404);
    expect((await fetch(`${demo}/xx/sitemap.xml`)).status).toBe(404);
  });
});
