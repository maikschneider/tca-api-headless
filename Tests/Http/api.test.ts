// Real HTTP against the DDEV site set up by `ddev init-typo3`: path lookup,
// composed pages, meta, navigation, bootstrap, forms, login, search and sitemaps in
// English and German. Every body is validated against the OpenAPI document the
// CLI writes for its site (contract.ts), which must also equal the one served
// over HTTP, and kept to type-check it against the generated client.
//
//   TYPO3_BASE_URL  site base (default http://tca-api-headless.ddev.site)
//   FE_SESSION      frontend session cookie value of the fixture user "member"
//                   (ddev fe-session member)
//   BE_SESSION      backend session cookie value of an administrator
//                   (ddev be-session admin)
import { afterAll, describe, expect, test } from 'bun:test';
import type { ValidateFunction } from 'ajv/dist/2020.js';
import { assertContract, base, type Json, type Site, site, sites, template, validator, writeRecords } from './contract';

const main = site('main');

afterAll(() => writeRecords('api'));

/** The text of Portable Text, a line per block. */
function plain(blocks: Json[]): string {
  return blocks.map((block) => block.children.map((span: Json) => span.text).join('')).join('\n');
}

/** The validator for the response the spec of a site documents for a GET of the API path. */
function validatorFor(apiPath: string, status: number, contract: Site = main): ValidateFunction {
  return validator(contract, template(contract, apiPath), 'get', status, 'application/ld+json');
}

/** GET a URL path, assert the status and that the body matches the spec of its site. */
async function get(path: string, status = 200, headers: Record<string, string> = {}): Promise<Json> {
  const response = await fetch(base + path, { headers });
  const text = await response.text();
  expect(response.status, `${path}: ${text.slice(0, 300)}`).toBe(status);
  expect(response.headers.get('content-type')).toBe('application/ld+json');
  expect(response.headers.has('x-tca-api-cache')).toBe(false);

  const body = JSON.parse(text);
  assertContract(base + path, 'get', status, 'application/ld+json', body);

  return body;
}

async function lookUp(language: '' | '/de', path: string): Promise<number[]> {
  const collection = await get(`${language}/_api/headless_pages?path=${encodeURIComponent(path)}`);
  expect(collection['hydra:totalItems']).toBe(collection['hydra:member'].length);

  return collection['hydra:member'].map((page: Json) => page.uid);
}

describe('path lookup', () => {
  test('finds the root, a nested and a translated page', async () => {
    expect(await lookUp('', '/')).toEqual([1]);
    expect(await lookUp('', '/section/child')).toEqual([6]);
    expect(await lookUp('', '/navigation/products/a/details')).toEqual([77]);
    expect(await lookUp('/de', '/')).toEqual([1]);
    expect(await lookUp('/de', '/ueber-uns')).toEqual([2]);
  });

  test('carries the title of the URL', async () => {
    const member = (await get('/_api/headless_pages?path=/meta-explicit'))['hydra:member'][0];
    expect(member.title).toEqual({ page: 'Explicit SEO title', document: 'Explicit SEO title' });
  });

  test('answers a miss with an empty collection', async () => {
    expect(await lookUp('', '/missing')).toEqual([]);
    expect(await lookUp('/de', '/about')).toEqual([]);
    expect(await lookUp('', '/members')).toEqual([]);
    expect(await get('/_api/headless_pages?path=/missing')).not.toHaveProperty('redirect');
  });

  test('a miss carries the error page of the site in the request language', async () => {
    expect((await get('/_api/headless_pages?path=/missing')).errorPage.title).toBe('Page not found');
    expect((await get('/de/_api/headless_pages?path=/about')).errorPage.title).toBe('Seite nicht gefunden');
    expect(await get('/_api/headless_pages?path=/about')).not.toHaveProperty('errorPage');
    expect(await get('/_api/headless_pages?path=/old-about')).not.toHaveProperty('errorPage');
  });

  test('answers a redirected path with the redirect of EXT:redirects', async () => {
    const redirect = async (language: '' | '/de', path: string): Promise<Json> => {
      const collection = await get(`${language}/_api/headless_pages?path=${encodeURIComponent(path)}`);
      expect(collection['hydra:member']).toEqual([]);

      return collection.redirect;
    };

    expect(await redirect('', '/old-about')).toEqual({ url: `${base}/about`, statusCode: 301 });
    expect(await redirect('/de', '/alt')).toEqual({ url: `${base}/de/ueber-uns`, statusCode: 301 });
    expect(await redirect('', '/legacy/42')).toEqual({ url: 'https://example.org/items/42', statusCode: 302 });
    // The page at the path comes second, like in the frontend.
    expect(await redirect('', '/shortcuts/moved')).toEqual({ url: 'https://example.org/moved', statusCode: 307 });
  });

  test('never lists pages without a path', async () => {
    for (const query of ['', '?path=', '?path[]=/about', '?itemsPerPage=50']) {
      const error = await get(`/_api/headless_pages${query}`, 400);
      expect(error['hydra:description']).toBe('The query parameter "path" is required.');
    }
  });

  test('leads to the composed page in a second request', async () => {
    const [uid] = await lookUp('/de', '/ueber-uns');
    const page = await get(`/de/_api/headless_pages/${uid}`);

    expect(page.title).toBe('Über uns');
    expect(page.meta.canonical).toBe(`${base}/de/ueber-uns`);
  });
});

describe('composed page', () => {
  test('a link page or shortcut leads to its target in the request language', async () => {
    expect((await get('/_api/headless_pages/1501')).target).toEqual({ uid: 1510, url: `${base}/shortcuts/target` });
    expect((await get('/de/_api/headless_pages/1501')).target).toEqual({ uid: 1510, url: `${base}/de/verknuepfungen/ziel` });
    expect((await get('/_api/headless_pages/1509')).target).toEqual({ uid: null, url: `${base}/other/other-page` });
    expect((await get('/_api/headless_pages/1506')).target).toBeNull();
    expect(await get('/_api/headless_pages/1510')).not.toHaveProperty('target');
  });

  test('groups content into regions in both languages', async () => {
    const en = await get('/_api/headless_pages/1');
    const de = await get('/de/_api/headless_pages/1');

    expect(en.title).toBe('Home');
    expect(de.title).toBe('Start');
    expect(Object.keys(en.regions)).toContain('main');
  });

  test('links carry target and title in both languages', async () => {
    const content = async (language: '' | '/de', header: string): Promise<Json> =>
      (await get(`${language}/_api/headless_pages/1`)).regions.main.find((entry: Json) => entry.header === header);

    expect((await content('', 'Just a header')).header_link).toEqual({ href: `${base}/about`, target: '_blank', title: 'About us' });
    expect((await content('/de', 'Nur eine Überschrift')).header_link).toEqual({ href: `${base}/de/ueber-uns`, target: null, title: null });
    expect((await content('', 'Text and media')).bodytext[0].markDefs).toEqual([
      { _key: 'k0', _type: 'link', href: 'https://example.org/article', target: '_blank', title: 'Opens in a new window' },
    ]);
    expect((await content('/de', 'Rich text DE')).bodytext[0].markDefs[0]).toMatchObject({ target: null, title: 'Über uns' });
  });

  test('code blocks keep their language and whitespace', async () => {
    const content = (await get('/_api/headless_pages/1')).regions.main.find((entry: Json) => entry.header === 'Text and media');

    expect(content.bodytext.slice(1, 3)).toEqual([
      { _type: 'code', _key: 'k5', language: 'yaml', code: 'tca_api_headless:\n    enabled: true' },
      { _type: 'code', _key: 'k6', code: 'if (a && b) {\n    run();\n}' },
    ]);
  });

  test('tables keep their header row, header column, spans and marks', async () => {
    const content = (await get('/_api/headless_pages/1')).regions.main.find((entry: Json) => entry.header === 'Text and media');
    const table = content.bodytext[3];

    expect(table).toMatchObject({ _type: 'table', caption: { children: [{ text: 'Formulas' }] } });
    expect(table.rows.map((row: Json) => [row.header, row.cells.map((cell: Json) => [cell.header, cell.colSpan, cell.children.map((span: Json) => span.text).join('')])])).toEqual([
      [true, [[true, 1, 'Element'], [true, 1, 'Formula']]],
      [false, [[true, 1, 'Water'], [false, 1, 'H2O, see About and more']]],
      [false, [[false, 2, 'E = mc2']]],
    ]);
    expect(table.rows[1].cells[1].markDefs.map((link: Json) => link.href)).toEqual([`${base}/about`]);
    expect(table.rows[2].cells[0].children[1].marks).toEqual(['sup']);
  });

  test('regions follow the backend layout', async () => {
    const page = await get('/_api/headless_pages/6');

    expect(Object.keys(page.regions)).toEqual(['content', 'aside', 'right']);
  });

  test('answers a page of another site like a missing one', async () => {
    const missing = await get('/_api/headless_pages/999', 404);

    expect(await get('/_api/headless_pages/11', 404)).toEqual(missing);
  });

  test('a page not found keeps 404 and carries the error page of its own site only', async () => {
    const missing = await get('/de/_api/headless_pages/999', 404);
    expect(missing['hydra:title']).toBe('Not Found');
    expect(missing.errorPage).toEqual(await get('/de/_api/headless_pages/2000'));
    expect(missing.errorPage.regions.main.map((content: Json) => content.header)).toEqual(['Seite nicht gefunden']);
    // The site "second" points its error handling to the error page of "main".
    expect(await get('/second/_api/headless_pages/999', 404)).not.toHaveProperty('errorPage');
    expect(await get('/_api/headless_navigation/999', 404)).not.toHaveProperty('errorPage');
  });
});

describe('content types', () => {
  const content = async (language: '' | '/de', uid: number): Promise<Json> =>
    (await get(`${language}/_api/headless_pages/900`)).regions.main.find((entry: Json) => entry.uid === uid);

  test('html is raw, textpic has text and images, headers keep their extras', async () => {
    expect((await content('', 900)).bodytext).toBe('<div class="embed"><script>track()</script></div>');
    expect((await content('', 901)).image.map((file: Json) => file.name)).toEqual(['og-image.png', 'landscape.jpg']);
    expect(await content('', 902)).toMatchObject({
      subheader: 'Below the header',
      header_layout: 2,
      header_position: 'center',
      frame_class: 'ruler-before',
      space_before_class: 'small',
      space_after_class: 'large',
      layout: 1,
    });
  });

  test('images are served at every URL of their variants, absolute on the TYPO3 host', async () => {
    const [, landscape] = (await content('', 901)).image;
    const { fallback, sources } = landscape.variants.default;

    expect(landscape.publicUrl).toBe(`${base}/fileadmin/landscape.jpg`);
    expect(landscape.metadata.alternative).toBe('A landscape');
    expect([fallback.width, fallback.height]).toEqual([2560, 1707]);
    expect(sources.map((source: Json) => [source.format, source.srcset.map((candidate: Json) => candidate.width)])).toEqual([['webp', [640, 1024, 1440, 1920, 2560]]]);
    for (const [url, type] of [[fallback.url, 'image/jpeg'], ...sources[0].srcset.map((candidate: Json) => [candidate.url, 'image/webp'])]) {
      expect(url.startsWith(`${base}/fileadmin/_processed_/`)).toBe(true);
      const response = await fetch(url);
      expect([response.status, response.headers.get('content-type')]).toEqual([200, type]);
    }
  });

  test('a shortcut holds the visible records in the request language', async () => {
    const headers = (shortcut: Json): string[] => shortcut.records.map((record: Json) => record.header);

    expect(headers(await content('', 903))).toEqual(['Listed fallback type', 'Shared text', 'Translated for members']);
    expect(headers(await content('/de', 903))).toEqual(['Geteilter Text']);
    expect(headers((await content('', 904)).records[0])).toEqual(['Inside the inner shortcut']);
  });

  test('a menu lists the pages the navigation lists, leading where they lead', async () => {
    for (const language of ['', '/de'] as const) {
      const page = await get(`${language}/_api/headless_pages/1500`);
      const menu = page.regions.main.find((entry: Json) => entry.CType === 'menu_subpages').menu;
      const navigation = await get(`${language}/_api/headless_navigation/1500?depth=1`);
      const entries = (items: Json[]): Json[] => items.map(({ uid, title, url, target }: Json) => ({ uid, title, url, target }));

      expect(menu.length).toBeGreaterThan(0);
      expect(entries(menu)).toEqual(entries(navigation.children));
    }
  });
});

describe('site-specific content catalog', () => {
  // "catalog" delivers text, the two content types of the content_catalog
  // fixture and shortcut, and table as fallback type; "main" the built-in types.
  const types = (page: Json): [number, string][] => page.regions.main.map((content: Json) => [content.uid, content.CType]);

  test('each site delivers the content types it lists', async () => {
    expect(types(await get('/catalog/_api/headless_pages/1800'))).toEqual([
      [1800, 'text'],
      [1801, 'catalog_teaser'],
      [1802, 'catalog_accordion'],
      [1803, 'table'],
      [1806, 'shortcut'],
    ]);
    expect(types(await get('/_api/headless_pages/1810'))).toEqual([
      [1810, 'text'],
      [1812, 'table'],
    ]);
  });

  test('project types carry their processed, related and nested columns', async () => {
    const [, teaser, accordion] = (await get('/catalog/_api/headless_pages/1800')).regions.main;

    expect(teaser.tx_contentcatalog_tags).toEqual(['news', 'events']);
    expect(teaser.tx_contentcatalog_categories.map((category: Json) => category.title)).toEqual(['News', 'Events']);
    expect(teaser).not.toHaveProperty('tx_contentcatalog_internal');
    expect(accordion.tx_contentcatalog_items.map((item: Json) => item.title)).toEqual(['First question', 'Second question']);
  });

  test('the contract of the site rejects other content types and untyped columns', async () => {
    const page = await get('/catalog/_api/headless_pages/1800');
    const withContent = (change: (contents: Json[]) => Json[]): Json => ({ ...page, regions: { main: change(page.regions.main) } });
    const validate = validatorFor('/_api/headless_pages/1800', 200, site('catalog'));

    expect(validate(withContent((contents) => [...contents, { uid: 1, CType: 'bullets', header: 'Unlisted' }]))).toBe(false);
    expect(validate(withContent((contents) => contents.map((content) => (content.CType === 'catalog_teaser' ? { ...content, tx_contentcatalog_tags: 'news' } : content))))).toBe(false);
  });
});

describe('containers', () => {
  // "grid" delivers the b13/container types of the headless_grid fixture, with div as fallback type.
  type Outline = [number, string, Record<string, Outline[]>?];
  const outline = (contents: Json[]): Outline[] =>
    contents.map((content) => {
      const nested = content.regions ?? (content.records === undefined ? undefined : { records: content.records });
      return nested === undefined
        ? [content.uid, content.CType]
        : [content.uid, content.CType, Object.fromEntries(Object.entries<Json[]>(nested).map(([name, children]) => [name, outline(children)]))];
    });

  test('nest their children, fallback types and shortcuts in every language', async () => {
    expect(outline((await get('/grid/_api/headless_pages/5000')).regions.main).slice(0, 3)).toEqual([
      [5000, 'text'],
      [5001, 'grid_columns', {
        left: [[5002, 'text'], [5003, 'grid_section', { 210: [[5005, 'div'], [5004, 'text']] }], [5006, 'text']],
        right: [[5007, 'text']],
      }],
      [5011, 'shortcut', { records: [[5020, 'grid_section', { 210: [[5021, 'text']] }]] }],
    ]);
    expect(outline((await get('/grid/de/_api/headless_pages/5000')).regions.main).slice(0, 2)).toEqual([
      [5000, 'text'],
      [5001, 'grid_columns', { left: [[5002, 'text']], right: [[5007, 'text']] }],
    ]);
    await get('/grid/fr/_api/headless_pages/5000');
  });

  test('the contract of the site rejects untyped children', async () => {
    const page = await get('/grid/_api/headless_pages/5000');
    const [intro, columns, ...rest] = page.regions.main;
    const validate = validatorFor('/_api/headless_pages/5000', 200, site('grid'));
    const withLeft = (left: Json[]): Json => ({ ...page, regions: { main: [intro, { ...columns, regions: { ...columns.regions, left } }, ...rest] } });

    expect(validate(withLeft(columns.regions.left))).toBe(true);
    expect(validate(withLeft([...columns.regions.left, { uid: 1, CType: 'bullets', header: 'Unlisted' }]))).toBe(false);
    expect(validate(withLeft([{ ...columns.regions.left[0], bodytext: '<p>Left</p>' }]))).toBe(false);
  });
});

describe('breadcrumbs', () => {
  test('lead from the site root to the page in the request language', async () => {
    const trail = async (language: '' | '/de'): Promise<Json[]> =>
      (await get(`${language}/_api/headless_pages/708`)).breadcrumbs.map(({ uid, title, url }: Json) => ({ uid, title, url }));

    expect(await trail('')).toEqual([
      { uid: 1, title: 'Home', url: `${base}/` },
      { uid: 700, title: 'Trail', url: `${base}/trail` },
      { uid: 701, title: 'Not in menu', url: `${base}/trail/not-in-menu` },
      { uid: 708, title: 'Destination', url: `${base}/trail/destination` },
    ]);
    expect(await trail('/de')).toEqual([
      { uid: 1, title: 'Start', url: `${base}/de/` },
      { uid: 700, title: 'Pfad', url: `${base}/de/pfad` },
      { uid: 701, title: 'Nicht im Menü', url: `${base}/de/pfad/nicht-im-menue` },
      { uid: 708, title: 'Ziel', url: `${base}/de/pfad/ziel` },
    ]);
  });
});

describe('languages', () => {
  test('list the page in every site language with hreflang alternates in meta', async () => {
    const page = await get('/de/_api/headless_pages/800');

    expect(page.languages.map(({ languageId, url, available, active }: Json) => ({ languageId, url, available, active }))).toEqual([
      { languageId: 0, url: `${base}/translated`, available: true, active: false },
      { languageId: 1, url: `${base}/de/uebersetzt`, available: true, active: true },
      { languageId: 2, url: `${base}/fr/traduit`, available: true, active: false },
      { languageId: 3, url: `${base}/es/translated`, available: true, active: false },
      { languageId: 4, url: `${base}/it/tradotto`, available: true, active: false },
    ]);
    expect(page.meta.alternates).toEqual([
      { hreflang: 'en-US', href: `${base}/translated` },
      { hreflang: 'de-DE', href: `${base}/de/uebersetzt` },
      { hreflang: 'fr-FR', href: `${base}/fr/traduit` },
      { hreflang: 'it-IT', href: `${base}/it/tradotto` },
      { hreflang: 'x-default', href: `${base}/translated` },
    ]);
  });

  test('leave out versions the frontend does not serve', async () => {
    const page = await get('/_api/headless_pages/801');

    expect(page.languages.map(({ url }: Json) => url)).toEqual([
      `${base}/untranslated`,
      null,
      null,
      `${base}/es/untranslated`,
      `${base}/it/untranslated`,
    ]);
    expect(page.meta.alternates).toEqual([]);
  });
});

describe('meta', () => {
  test('canonical falls back to the absolute page URL in the request language', async () => {
    const en = await get('/_api/headless_pages/40');
    const de = await get('/de/_api/headless_pages/40');

    expect(en.meta).toEqual({
      title: { page: 'Meta defaults', document: 'Meta defaults' },
      robots: 'index,follow',
      canonical: `${base}/meta-defaults`,
      schema: {
        '@context': 'https://schema.org',
        '@type': 'WebPage',
        url: `${base}/meta-defaults`,
        name: 'Meta defaults',
        inLanguage: 'en-US',
        isPartOf: { '@type': 'WebSite', url: `${base}/`, inLanguage: 'en-US' },
        breadcrumb: {
          '@type': 'BreadcrumbList',
          itemListElement: [
            { '@type': 'ListItem', position: 1, name: 'Home', item: `${base}/` },
            { '@type': 'ListItem', position: 2, name: 'Meta defaults', item: `${base}/meta-defaults` },
          ],
        },
      },
      alternates: [
        { hreflang: 'en-US', href: `${base}/meta-defaults` },
        { hreflang: 'de-DE', href: `${base}/de/meta-standard` },
        { hreflang: 'x-default', href: `${base}/meta-defaults` },
      ],
      twitter: { card: null, title: null, description: null, images: [] },
    });
    expect(de.meta.canonical).toBe(`${base}/de/meta-standard`);
    expect(de.meta.schema.inLanguage).toBe('de-DE');
    expect(de.meta.title).toEqual({ page: 'Meta Standard', document: 'Meta Standard' });
  });

  test('robots reflects no_index and no_follow, noindex drops the canonical', async () => {
    const notIndexed = await get('/_api/headless_pages/42');

    expect(notIndexed.meta.robots).toBe('noindex,nofollow');
    expect(notIndexed.meta.canonical).toBeNull();
    expect(notIndexed.meta.schema.url).toBe(`${base}/not-indexed`);
    expect((await get('/de/_api/headless_pages/44')).meta.robots).toBe('index,nofollow');
  });

  test('an explicit canonical wins and page links follow the language', async () => {
    const explicit = await get('/_api/headless_pages/41');
    expect(explicit.meta.canonical).toBe('https://example.com/canonical');
    expect(explicit.canonical_link).toEqual({ href: 'https://example.com/canonical', target: null, title: 'Canonical title' });
    expect((await get('/_api/headless_pages/43')).meta.canonical).toBe(`${base}/about`);
    expect((await get('/de/_api/headless_pages/43')).meta.canonical).toBe(`${base}/de/ueber-uns`);
  });

  test('og_image is absolute', async () => {
    const [image] = (await get('/_api/headless_pages/41')).og_image;

    expect(image.publicUrl).toMatch(new RegExp(`^${base}/fileadmin/\\S+\\.png$`));
  });

  test('twitter holds the Twitter card tags EXT:seo renders, per language', async () => {
    const image = expect.stringMatching(new RegExp(`^${base}/fileadmin/\\S+\\.png$`));

    expect((await get('/_api/headless_pages/50')).meta.twitter).toEqual({
      card: 'summary_large_image',
      title: 'Twitter title',
      description: 'Twitter description',
      images: [{ url: image, alt: 'Twitter image' }],
    });
    expect((await get('/de/_api/headless_pages/50')).meta.twitter).toEqual({
      card: 'summary',
      title: 'Twitter-Titel',
      description: null,
      images: [{ url: image, alt: 'Twitter-Bild' }],
    });
    expect((await get('/_api/headless_pages/52')).meta.twitter).toEqual({ card: 'summary', title: null, description: null, images: [] });
  });
});

describe('frontend base', () => {
  // The site "second" has the frontend base https://www.example.org/.
  test('moves page URLs to the frontend host', async () => {
    const page = await get('/second/_api/headless_pages/30');

    expect(page.meta.canonical).toBe('https://www.example.org/');
    expect(page.meta.schema.url).toBe('https://www.example.org/');
    expect(page.breadcrumbs.map((entry: Json) => entry.url)).toEqual(['https://www.example.org/']);
    expect(page.languages.map((language: Json) => language.url)).toEqual(['https://www.example.org/']);

    const navigation = await get('/second/_api/headless_navigation/30');
    expect(navigation.url).toBe('https://www.example.org/');
    expect(navigation.children.map((child: Json) => child.url)).toEqual(['https://www.example.org/second-child']);
  });

  test('looks up paths below the site base on the TYPO3 host', async () => {
    const lookup = await get(`/second/_api/headless_pages?path=${encodeURIComponent('/second-child')}`);

    expect(lookup['hydra:member'].map((page: Json) => page.uid)).toEqual([31]);
  });
});

describe('navigation', () => {
  const summary = (entry: Json): Json => ({ title: entry.title, url: entry.url, children: entry.children.map(summary) });

  test('returns the tree to the configured depth in both languages', async () => {
    const en = await get('/_api/headless_navigation/70');
    const de = await get('/de/_api/headless_navigation/70');

    expect(summary(en.children[0])).toEqual({
      title: 'Products',
      url: `${base}/navigation/products`,
      children: [{ title: 'Product A', url: `${base}/navigation/products/a`, children: [] }],
    });
    expect(summary(de.children[0])).toEqual({
      title: 'Produkte',
      url: `${base}/de/navigation/produkte`,
      children: [{ title: 'Produkt A', url: `${base}/de/navigation/produkte/a`, children: [] }],
    });
  });

  test('has no list', async () => {
    const response = await fetch(`${base}/_api/headless_navigation?path=/`);

    expect(response.status).toBe(405);
  });

  test('the depth parameter sets the levels up to the site maximum', async () => {
    const products = async (depth: string): Promise<Json> => summary((await get(`/_api/headless_navigation/70?depth=${depth}`)).children[0]);
    const details = { title: 'Product A details', url: `${base}/navigation/products/a/details`, children: [] };

    expect((await products('1')).children).toEqual([]);
    expect((await products('3')).children[0].children).toEqual([details]);
    expect(await products('9')).toEqual(await products('3'));
  });

  test('an invalid depth is a bad request', async () => {
    for (const depth of ['0', '-1', 'all']) {
      expect((await get(`/_api/headless_navigation/70?depth=${depth}`, 400))['@type']).toBe('hydra:Error');
    }
  });

  test('the current page marks itself as current and its ancestors as active', async () => {
    const state = (entry: Json): Json => ({ title: entry.title, current: entry.current, active: entry.active, children: entry.children.map(state) });
    const navigation = await get('/_api/headless_navigation/70?current=74');

    expect(state(navigation.children[0])).toEqual({
      title: 'Products',
      current: false,
      active: true,
      children: [{ title: 'Product A', current: true, active: true, children: [] }],
    });
    expect(state(await get('/_api/headless_navigation/70?current=84'))).toEqual(state(await get('/_api/headless_navigation/70')));
    expect((await get('/_api/headless_navigation/70?current=home', 400))['@type']).toBe('hydra:Error');
  });
});

describe('free-mode translations', () => {
  const headers = (contents: Json[]): string[] => contents.map((content) => content.header);

  test('regions hold the content of the request language', async () => {
    const fr = await get('/fr/_api/headless_pages/600');

    expect(fr.title).toBe('Libre');
    expect(headers(fr.regions.main)).toEqual(['Brut', 'Premier', 'All languages', 'Deuxième', 'Média']);
    expect(headers(fr.regions.left)).toEqual(['À gauche']);
    expect(headers((await get('/es/_api/headless_pages/600')).regions.main)).toEqual(['First', 'Second', 'All languages', 'Media']);
  });

  test('navigation has translated titles and URLs', async () => {
    const fr = await get('/fr/_api/headless_navigation/600');
    const es = await get('/es/_api/headless_navigation/600');

    expect(fr.url).toBe(`${base}/fr/libre`);
    expect(fr.children.map((child: Json) => [child.title, child.url])).toEqual([['Enfant', `${base}/fr/libre/enfant`]]);
    expect(es.children.map((child: Json) => child.url)).toEqual([`${base}/es/free/child`, `${base}/es/free/untranslated`]);
  });
});

describe('contract', () => {
  test('every site serves the document of the CLI in every language, to every audience', async () => {
    const audiences: Record<string, string>[] = [
      {},
      { Cookie: `fe_typo_user=${process.env.FE_SESSION ?? ''}` },
      { Cookie: `be_typo_user=${process.env.BE_SESSION ?? ''}`, 'X-TCA-API-Preview': '1' },
    ];
    for (const { identifier, spec: document, bases } of sites) {
      for (const languageBase of bases) {
        for (const headers of audiences) {
          const response = await fetch(`${base}${languageBase}_api/openapi.json`, { headers });
          expect(response.status, `${identifier} ${languageBase}`).toBe(200);
          expect(await response.json(), `${identifier} ${languageBase} ${Object.keys(headers)}`).toEqual(document);
        }
      }
    }
  });

  test('every site answers its root page, navigation and bootstrap within its own contract in every language', async () => {
    for (const { identifier, spec: document, bases, rootPageId } of sites) {
      const paths = ['/_api/headless_pages/{uid}', '/_api/headless_navigation/{uid}', '/_api/headless_bootstrap', '/_api/headless_markdown/{uid}', '/_api/headless_llms']
        .filter((path) => document.paths[path] !== undefined)
        .map((path) => path.replace('{uid}', String(rootPageId)));
      const statuses: number[] = [];
      for (const languageBase of bases) {
        for (const path of paths) {
          const url = `${base}${languageBase}${path.slice(1)}`;
          const response = await fetch(url);
          // A root page without a translation in the request language answers 404.
          expect([200, 404], url).toContain(response.status);
          const mediaType = (response.headers.get('content-type') ?? '').split(';')[0];
          assertContract(url, 'get', response.status, mediaType, mediaType === 'text/markdown' ? await response.text() : await response.json());
          statuses.push(response.status);
        }
      }
      expect(paths.length === 0 || statuses.includes(200), identifier).toBe(true);
    }
  }, 30000);

  test('the validation rejects bodies that break the contract', async () => {
    const page = await get('/_api/headless_pages/1');
    const navigation = await get('/_api/headless_navigation/70');
    const lookup = await get('/_api/headless_pages?path=/');
    const composed = await get('/_api/headless_pages/900');
    const withContent = (change: (content: Json) => Json): Json => ({ ...composed, regions: { main: composed.regions.main.map(change) } });
    const broken: [string, Json][] = [
      ['/_api/headless_pages/1', { ...page, meta: { ...page.meta, robots: 'all' } }],
      ['/_api/headless_pages/1', { ...page, canonical_link: 'https://example.com/canonical' }],
      ['/_api/headless_navigation/70', { ...navigation, url: 'not a URL' }],
      ['/_api/headless_pages', { ...lookup, 'hydra:member': [{ uid: '1' }] }],
      ['/_api/headless_pages', { ...lookup, errorPage: { title: 'Page not found' } }],
      ['/_api/headless_pages/900', withContent((content) => (content.CType === 'html' ? { ...content, bodytext: [] } : content))],
      ['/_api/headless_pages/900', withContent(({ records, ...content }) => content)],
    ];

    for (const [apiPath, body] of broken) {
      expect(validatorFor(apiPath, 200)(body), apiPath).toBe(false);
    }
    const notFound = await get('/_api/headless_pages/999', 404);
    expect(validatorFor('/_api/headless_pages/999', 404)({ ...notFound, errorPage: { ...notFound.errorPage, regions: 'none' } })).toBe(false);
  });
});

describe('login-protected pages', () => {
  const member = { Cookie: `fe_typo_user=${process.env.FE_SESSION ?? ''}` };

  test('are served with the session of a member only', async () => {
    expect(process.env.FE_SESSION ?? '').not.toBe('');

    await get('/_api/headless_pages/401', 404);
    await get('/de/_api/headless_pages/401', 404);
    expect(await lookUp('', '/access/members')).toEqual([]);

    expect((await get('/_api/headless_pages/401', 200, member)).title).toBe('Members');
    expect((await get('/de/_api/headless_pages/401', 200, member)).title).toBe('Mitglieder');
    const lookup = await get(`/_api/headless_pages?path=${encodeURIComponent('/access/members')}`, 200, member);
    expect(lookup['hydra:member'].map((page: Json) => page.uid)).toEqual([401]);
  });

  test('compose content and navigation for a member only', async () => {
    const headers = (page: Json): string[] => page.regions.main.map((content: Json) => content.header);
    const titles = (entry: Json): string[] => entry.children.map((child: Json) => child.title);

    expect(headers(await get('/_api/headless_pages/400'))).toEqual(['Public', 'Public in English']);
    expect(headers(await get('/_api/headless_pages/400', 200, member))).toEqual(['Public', 'For members', 'Members image', 'Public in English']);
    expect(headers(await get('/de/_api/headless_pages/400', 200, member))).toEqual(['Öffentlich', 'Für Mitglieder', 'Mitgliederbild', 'Nur für Mitglieder auf Deutsch']);
    expect(titles(await get('/_api/headless_navigation/400'))).toEqual(['Hide at login', 'Translated for members']);
    expect(titles(await get('/de/_api/headless_navigation/400', 200, member))).toEqual(['Mitglieder', 'Übersetzt für Mitglieder']);
  });

  test('show a member the pages of its groups in the bootstrap, with no user data', async () => {
    const access = (bootstrap: Json): Json => bootstrap.navigations.main.children.find((child: Json) => child.uid === 400);

    const anonymous = await get('/_api/headless_bootstrap');
    const forMember = await get('/_api/headless_bootstrap', 200, member);
    expect(forMember.navigations.main).toEqual(await get('/_api/headless_navigation/1', 200, member));
    expect(access(forMember).children.map((child: Json) => child.uid)).toContain(401);
    expect(access(anonymous).children.map((child: Json) => child.uid)).not.toContain(401);
    expect({ ...forMember, navigations: null }).toEqual({ ...anonymous, navigations: null });
  });
});

describe('preview', () => {
  const editor = { Cookie: `be_typo_user=${process.env.BE_SESSION ?? ''}`, 'X-TCA-API-Preview': '1' };

  test('serves a page below a hidden section with its preview state', async () => {
    expect(process.env.BE_SESSION ?? '').not.toBe('');
    const path = `/_api/headless_pages?path=${encodeURIComponent('/access/hidden-section/page')}`;

    expect((await get(path))['hydra:member']).toEqual([]);
    const lookup = await get(path, 200, editor);
    expect(lookup['hydra:member'].map((page: Json) => [page.uid, page.previewState.versionState])).toEqual([[407, 'live']]);
    expect((await get('/_api/headless_pages/406', 200, editor)).previewState.hidden).toBe(true);
    expect((await get('/_api/headless_navigation/400', 200, editor)).children.map((child: Json) => child.uid)).toContain(406);
    const access = (await get('/_api/headless_bootstrap', 200, editor)).navigations.main.children.find((child: Json) => child.uid === 400);
    expect(access.children.map((child: Json) => child.uid)).toContain(406);
  });
});

describe('forms', () => {
  const demoOrigin = 'http://localhost:4321';

  // Validates a forms response against the schema the spec documents for the operation and status.
  async function form(method: 'get' | 'post', path: string, status: number, init: RequestInit = {}, cacheControl: string | RegExp = 'no-store'): Promise<Json> {
    const response = await fetch(base + path, { method: method.toUpperCase(), ...init });
    const text = await response.text();
    expect(response.status, `${path}: ${text.slice(0, 300)}`).toBe(status);
    if (typeof cacheControl === 'string') {
      expect(response.headers.get('cache-control')).toBe(cacheControl);
    } else {
      // TYPO3 13 replaces the Cache-Control of responses to a backend session.
      expect(response.headers.get('cache-control') ?? '').toMatch(cacheControl);
    }
    const body = JSON.parse(text);
    assertContract(base + path, method, status, response.headers.get('content-type') ?? '', body);

    return body;
  }

  function post(body: unknown, status: number, headers: Record<string, string> = {}): Promise<Json> {
    return form('post', '/_api/headless_forms', status, {
      headers: { 'Content-Type': 'application/json', ...headers },
      body: JSON.stringify(body),
    });
  }

  function submission(interaction: Json, values: Json, requestId: string, uid = 1600, action = 'submit'): Json {
    return {
      protocolVersion: 1,
      form: uid,
      state: interaction.state,
      expectedRevision: interaction.revision,
      action,
      requestId,
      values: interaction.definition.honeypot === null ? values : { ...values, [interaction.definition.honeypot]: '' },
    };
  }

  const valid = { name: 'Jane', email: 'jane@example.com', topic: 'support', message: 'Hello there' };

  test('begin, reject, complete and replay an interaction', async () => {
    const begun = await form('get', '/_api/headless_forms/1600', 200);
    expect(begun.definition.elements.map((element: Json) => element.type)).toEqual(['Text', 'Email', 'SingleSelect', 'Fieldset']);
    expect((await post({ protocolVersion: 1, form: 1600, state: begun.state, intent: 'resume' }, 200)).status).toBe('active');

    const rejected = await post(submission(begun, { ...valid, email: 'nope' }, `http-${crypto.randomUUID()}`), 422, { Origin: demoOrigin });
    expect(rejected.fieldErrors.map((error: Json) => error.path)).toEqual([['email']]);

    const requestId = `http-${crypto.randomUUID()}`;
    const completed = await post(submission(rejected, valid, requestId), 200, { Origin: demoOrigin });
    expect(plain(completed.completion.message)).toBe('Thank you for your message.');
    expect(await post(submission(rejected, valid, requestId), 200)).toEqual(completed);
    expect(await post({ protocolVersion: 1, form: 1600, state: begun.state, intent: 'resume' }, 200)).toEqual(completed);
    expect((await post(submission(rejected, valid, `http-${crypto.randomUUID()}`), 409)).code).toBe('interaction_terminal');
  });

  test('translates the definition', async () => {
    const begun = await form('get', '/de/_api/headless_forms/1600', 200);
    expect(begun.actions[0].label).toBe('Absenden');
  });

  test('nests the values of dotted identifiers', async () => {
    const begun = await form('get', '/_api/headless_forms/1626', 200);
    expect(begun.values).toEqual({ person: { name: null, email: null }, address: { city: null, line: { 0: null } } });

    const rejected = await post(submission(begun, { person: { name: '' }, address: { line: { 0: 'ab' } } }, `http-${crypto.randomUUID()}`, 1626), 422);
    expect(rejected.fieldErrors.map((error: Json) => error.path)).toEqual([['person', 'name'], ['address', 'line', '0']]);
    expect(rejected.values).toEqual({ person: { name: '', email: null }, address: { city: null, line: { 0: 'ab' } } });
    expect((await post(submission(rejected, { 'person.name': 'Jane' }, `http-${crypto.randomUUID()}`, 1626), 400)).code).toBe('unknown_values');
    expect((await post(submission(rejected, { person: { name: null } }, `http-${crypto.randomUUID()}`, 1626), 400)).code).toBe('invalid_values');
  });

  test('serves the element and finisher of adapters', async () => {
    const id = () => `http-${crypto.randomUUID()}`;
    const address = { street: 'Hauptstraße 1', postalCode: '01099', city: 'Dresden', country: 'DE' };
    const begun = await form('get', '/_api/headless_forms/1684', 200);
    expect(begun.definition.elements[1]).toMatchObject({ type: 'AcmeAddress', valuePath: ['delivery', 'address'], countries: ['DE', 'AT'] });

    expect((await post(submission(begun, { name: 'Jane', delivery: { address: { ...address, country: 'FR' } } }, id(), 1684, 'next'), 400)).code).toBe('invalid_values');
    const rejected = await post(submission(begun, { name: 'Jane', delivery: { address: { ...address, postalCode: '1099' } } }, id(), 1684, 'next'), 422);
    expect(rejected.fieldErrors.map((error: Json) => error.path)).toEqual([['delivery', 'address', 'postalCode']]);

    const summary = await post(submission(rejected, { name: 'Jane', delivery: { address } }, id(), 1684, 'next'), 200);
    expect(summary.definition.summary[1].value).toEqual(Object.values(address));
    const completed = await post(submission(summary, {}, id(), 1684), 200);
    expect(completed.completion.results).toEqual([{ finisher: 'AcmeCrm', result: { reference: 'ACME-DRESDEN' } }, { finisher: 'Confirmation' }]);
  });

  test('answers flash messages and rich confirmation messages', async () => {
    const flash = await form('get', '/_api/headless_forms/1720', 200);
    const flashed = await post(submission(flash, { name: 'Jane', pin: '4711' }, `http-${crypto.randomUUID()}`, 1720), 200);
    expect(flashed.completion.results).toEqual([
      { finisher: 'FlashMessage', result: { title: 'Saved for Jane', message: 'Thanks, Jane.', severity: 'warning' } },
      { finisher: 'Confirmation' },
    ]);

    const rich = await form('get', '/_api/headless_forms/1721', 200);
    const confirmed = await post(submission(rich, { name: 'Jane' }, `http-${crypto.randomUUID()}`, 1721), 200);
    expect(confirmed.completion.message.length).toBeGreaterThan(1);
    expect(confirmed.completion.results).toEqual([{ finisher: 'Confirmation' }, { finisher: 'Confirmation' }]);
  });

  test('walks through the pages of a form and submits on the last', async () => {
    const id = () => `http-${crypto.randomUUID()}`;
    const begun = await form('get', '/_api/headless_forms/1620', 200);
    expect(begun.actions).toEqual([{ action: 'next', label: 'Continue' }]);
    expect((await post(submission(begun, { name: 'Jane' }, id(), 1620), 409)).code).toBe('action_not_allowed');

    const invalid = await post(submission(begun, { name: '' }, id(), 1620, 'next'), 422);
    expect(invalid.definition.step.id).toBe('step-person');
    const place = await post(submission(invalid, { name: 'Jane' }, id(), 1620, 'next'), 200);
    expect(place.definition.step.id).toBe('step-place');
    expect(place.actions.map((action: Json) => action.action)).toEqual(['back', 'next']);
    expect(await post({ protocolVersion: 1, form: 1620, state: begun.state, intent: 'resume' }, 200)).toEqual(place);

    const person = await post(submission(place, { city: '' }, id(), 1620, 'back'), 200);
    expect(person.values).toEqual({ name: 'Jane' });
    const again = await post(submission(person, { name: 'Jane' }, id(), 1620, 'next'), 200);
    const last = await post(submission(again, { city: 'Dresden' }, id(), 1620, 'next'), 200);
    expect(last.definition.step).toEqual({ id: 'step-message', type: 'Page', position: 3, label: 'Your message' });
    expect(last.actions.map((action: Json) => action.action)).toEqual(['back', 'submit']);

    const completed = await post(submission(last, { message: 'Hello there' }, id(), 1620), 200);
    expect(plain(completed.completion.message)).toBe('Application received.');
  });

  test('previews any page of a form for an editor', async () => {
    expect(process.env.BE_SESSION ?? '').not.toBe('');
    const editor = { headers: { Cookie: `be_typo_user=${process.env.BE_SESSION ?? ''}`, 'X-TCA-API-Preview': '1' } };
    const preview = await form('get', '/_api/headless_forms/1620?page=3', 200, editor, /\bno-store\b/);
    expect([preview.status, preview.pageCount, preview.definition.step.id, preview.state]).toEqual(['preview', 4, 'step-message', undefined]);
    expect((await form('get', '/_api/headless_forms/1620?page=4', 404, editor, /\bno-store\b/)).code).toBe('page_not_found');
    expect((await form('get', '/_api/headless_forms/1620?page=x', 400, editor, /\bno-store\b/)).code).toBe('invalid_request');
  });

  test('lists the entries of all pages on a summary page', async () => {
    const id = () => `http-${crypto.randomUUID()}`;
    const german = (body: Json, status: number): Promise<Json> =>
      form('post', '/de/_api/headless_forms', status, { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
    const begun = await form('get', '/de/_api/headless_forms/1628', 200);
    expect(begun.definition.summary).toBeNull();
    const person = { name: 'Jane', contact: 'email', interests: ['events'], country: 'DE', visit: '2027-03-28', newsletter: 'yes', pin: 'S3cr3t-P1n!', source: 'summary', address: { city: 'Dresden' } };
    const details = await german(submission(begun, person, id(), 1628, 'next'), 200);
    const summary = await german(submission(details, { message: 'Hallo' }, id(), 1628, 'next'), 200);

    expect(summary.definition.step).toEqual({ id: 'summary', type: 'SummaryPage', position: 2, label: 'Prüfen Sie Ihre Angaben' });
    expect(summary.definition.summary.map((entry: Json) => [entry.kind, entry.label, entry.value ?? null])).toEqual([
      ['field', 'Name', 'Jane'],
      ['field', 'Kontakt', 'Per E-Mail'],
      ['field', 'Interests', ['Veranstaltungen']],
      ['field', 'Country', 'Deutschland'],
      ['field', 'Visit', '28.03.2027'],
      ['field', 'Send me the newsletter', 'yes'],
      ['section', 'Adresse', null],
      ['field', 'City', 'Dresden'],
      ['field', 'Message', 'Hallo'],
    ]);
    expect(JSON.stringify(summary)).not.toContain('S3cr3t-P1n!');

    const completed = await german(submission(summary, {}, id(), 1628), 200);
    expect(completed.status).toBe('completed');
  });

  test('keeps numbers and the hidden value as strings', async () => {
    const begun = await form('get', '/_api/headless_forms/1651', 200);
    expect(begun.definition.elements.map((element: Json) => element.type)).toEqual(['Telephone', 'Url', 'Number', 'Hidden']);
    expect(begun.values).toEqual({ phone: null, website: null, amount: null, source: 'newsletter' });

    const values = { phone: '+49 351 123456', website: 'https://example.com', amount: '1,5', source: 'newsletter' };
    const rejected = await post(submission(begun, values, `http-${crypto.randomUUID()}`, 1651), 422);
    expect(rejected.fieldErrors.map((error: Json) => error.path)).toEqual([['amount'], ['amount']]);
    expect(rejected.values.amount).toBe('1,5');
    expect((await post(submission(rejected, { ...values, amount: 1.5 }, `http-${crypto.randomUUID()}`, 1651), 400)).code).toBe('invalid_values');

    const completed = await post(submission(rejected, { ...values, amount: '0' }, `http-${crypto.randomUUID()}`, 1651), 200);
    expect(plain(completed.completion.message)).toBe('We will call you back.');
  });

  test('takes options as values and lists for several choices', async () => {
    const begun = await form('get', '/_api/headless_forms/1652', 200);
    expect(begun.definition.elements.map((element: Json) => element.type)).toEqual(['Checkbox', 'Checkbox', 'RadioButton', 'MultiCheckbox', 'MultiSelect']);
    expect(begun.values).toEqual({ newsletter: null, terms: null, contact: null, interests: null, channels: null });

    const values = { newsletter: '', terms: '1', contact: 'email', interests: [], channels: [] };
    const rejected = await post(submission(begun, values, `http-${crypto.randomUUID()}`, 1652), 422);
    expect(rejected.fieldErrors.map((error: Json) => error.path)).toEqual([['channels']]);
    expect(rejected.values).toEqual(values);
    expect((await post(submission(rejected, { ...values, channels: ['Radio'] }, `http-${crypto.randomUUID()}`, 1652), 400)).code).toBe('invalid_values');

    const completed = await post(submission(rejected, { ...values, channels: ['web', '10'] }, `http-${crypto.randomUUID()}`, 1652), 200);
    expect(plain(completed.completion.message)).toBe('Your preferences are saved.');
  });

  test('serves static text and rich labels as Portable Text', async () => {
    const begun = await form('get', '/_api/headless_forms/1666', 200);
    const [intro, consent] = begun.definition.elements;
    expect([intro.type, intro.label, consent.type]).toEqual(['StaticText', 'Before you subscribe', 'Checkbox']);
    expect(intro.text.length).toBeGreaterThan(0);
    expect(consent.richLabel).toHaveLength(1);
    expect(begun.values).toEqual({ consent: null });
  });

  test('composes the content elements of a form and its confirmation', async () => {
    const begun = await form('get', '/_api/headless_forms/1668', 200);
    const contents = Object.fromEntries(begun.definition.elements.filter((element: { type: string }) => element.type === 'ContentElement').map((element: { id: string; content: unknown }) => [element.id, element.content]));
    expect(contents.privacy).toMatchObject({ uid: 1670, CType: 'text', header: 'Privacy' });
    expect([contents.hidden, contents['member-note'], contents.none]).toEqual([null, null, null]);

    const completed = await post(submission(begun, { name: 'Jane' }, `http-${crypto.randomUUID()}`, 1668), 200);
    expect(plain(completed.completion.message)).toBe('Request received.');
    expect(completed.completion.content.map((content: { uid: number }) => content.uid)).toEqual([1678]);
  });

  test('offers the countries of a CountrySelect by their codes', async () => {
    const begun = await form('get', '/_api/headless_forms/1654', 200);
    const [country, origin] = begun.definition.elements;
    expect(country.prompt).toBe('Please choose');
    expect(country.options.slice(0, 3)).toEqual([{ value: 'CH', label: 'Switzerland' }, { value: 'AT', label: 'Austria' }, { value: 'DE', label: 'Germany' }]);
    expect(origin.options.map((option: Json) => option.value)).toEqual(['AT', 'FR', 'DE', 'IT', 'ES']);
    expect((await form('get', '/de/_api/headless_forms/1654', 200)).definition.elements[0].options[0].label).toBe('Schweiz');

    const rejected = await post(submission(begun, { country: '', origin: 'FR' }, `http-${crypto.randomUUID()}`, 1654), 422);
    expect(rejected.fieldErrors.map((error: Json) => error.path)).toEqual([['country']]);
    expect((await post(submission(rejected, { country: 'Germany', origin: 'FR' }, `http-${crypto.randomUUID()}`, 1654), 400)).code).toBe('invalid_values');

    const completed = await post(submission(rejected, { country: 'DE', origin: 'FR' }, `http-${crypto.randomUUID()}`, 1654), 200);
    expect(plain(completed.completion.message)).toBe('We ship there.');
  });

  test('keeps dates as written in the format of their field', async () => {
    const begun = await form('get', '/_api/headless_forms/1656', 200);
    expect(begun.definition.elements.map((element: Json) => [element.type, element.format ?? null])).toEqual([['Date', null], ['Date', null], ['DatePicker', 'd.m.Y'], ['DatePicker', 'Y-m-d H:i']]);
    expect(begun.values).toEqual({ birthday: null, visit: '2027-03-28', pickup: null, delivery: '2027-01-15 10:30' });

    const values = { birthday: '2027-01-01', visit: '2027-03-28', pickup: '15.06.2027', delivery: '2027-02-03 04:05' };
    const rejected = await post(submission(begun, values, `http-${crypto.randomUUID()}`, 1656), 422);
    expect(rejected.fieldErrors.map((error: Json) => [error.path, error.message])).toEqual([[['birthday'], 'Born by 2026-12-31 at the latest']]);
    expect(rejected.values).toEqual(values);
    expect((await post(submission(rejected, { ...values, birthday: '2026-02-30' }, `http-${crypto.randomUUID()}`, 1656), 400)).code).toBe('invalid_values');
    expect((await post(submission(rejected, { ...values, pickup: '2027-06-15' }, `http-${crypto.randomUUID()}`, 1656), 400)).code).toBe('invalid_values');

    const completed = await post(submission(rejected, { ...values, birthday: '1990-05-17' }, `http-${crypto.randomUUID()}`, 1656), 200);
    expect(plain(completed.completion.message)).toBe('See you then.');
  });

  test('takes passwords without ever answering them', async () => {
    const secret = 'Corr3ct-Horse-Battery';
    const begun = await form('get', '/_api/headless_forms/1658', 200);
    expect(begun.definition.elements.map((element: Json) => element.type)).toEqual(['Text', 'AdvancedPassword']);
    const mismatch = await post(submission(begun, { name: 'Jane', password: { password: secret, confirmation: 'other' } }, `http-${crypto.randomUUID()}`, 1658, 'next'), 422);
    expect(mismatch.values).toEqual({ name: 'Jane', password: null });
    expect((await post(submission(mismatch, { name: 'Jane', password: secret }, `http-${crypto.randomUUID()}`, 1658, 'next'), 400)).code).toBe('invalid_values');

    const pinPage = await post(submission(mismatch, { name: 'Jane', password: { password: secret, confirmation: secret } }, `http-${crypto.randomUUID()}`, 1658, 'next'), 200);
    expect(pinPage.values).toEqual({ pin: null });
    const completed = await post(submission(pinPage, { pin: 'S3cr3t-P1n!' }, `http-${crypto.randomUUID()}`, 1658), 200);
    // Cores that no longer resolve the request in placeholders keep {request.arguments.pin} as it is.
    expect(plain(completed.completion.message)).toMatch(/^Account created for Jane\.(\{request\.arguments\.pin\})?$/);
    expect(JSON.stringify([begun, mismatch, pinPage, completed])).not.toContain(secret);
  });

  test('takes files as multipart parts and keeps them in the quarantine until the form is sent', async () => {
    const begun = await form('get', '/_api/headless_forms/1696', 200);
    expect(begun.definition.elements.map((element: Json) => [element.type, element.allowedMimeTypes ?? null])).toEqual([
      ['Text', null],
      ['FileUpload', ['text/plain', 'application/pdf']],
      ['ImageUpload', ['image/png']],
    ]);
    const multipart = (interaction: Json, values: Json, files: Record<string, File>): FormData => {
      const body = new FormData();
      body.append('payload', JSON.stringify(submission(interaction, values, `http-${crypto.randomUUID()}`, 1696)));
      for (const [part, file] of Object.entries(files)) {
        body.append(part, file);
      }
      return body;
    };

    const note = new File(['A text file.\n'], 'note.txt', { type: 'text/plain' });
    const rejected = await form('post', '/_api/headless_forms', 422, { body: multipart(begun, { name: '', document: [{ part: 'note' }] }, { note }) });
    expect(rejected.fieldErrors.map((error: Json) => error.path)).toEqual([['name']]);
    expect(rejected.values.document.map((file: Json) => [file.name, file.size, file.mediaType])).toEqual([['note.txt', 13, 'text/plain']]);
    expect(JSON.stringify(rejected)).not.toContain('quarantine');

    const disguised = new File(['Not an image.\n'], 'photo.png', { type: 'image/png' });
    const invalid = await form('post', '/_api/headless_forms', 422, { body: multipart(rejected, { name: 'Jane', photo: [{ part: 'photo' }] }, { photo: disguised }) });
    expect(invalid.fieldErrors.map((error: Json) => error.path)).toEqual([['photo']]);

    const completed = await post(submission(invalid, { name: 'Jane', document: [{ id: rejected.values.document[0].id }] }, `http-${crypto.randomUUID()}`, 1696), 200);
    expect(plain(completed.completion.message)).toBe('Thanks Jane.');

    // A file name that is no UTF-8 can't be part of a retry's fingerprint.
    const fresh = await form('get', '/_api/headless_forms/1696', 200);
    const encoder = new TextEncoder();
    const raw = new Uint8Array([
      ...encoder.encode(`--b\r\nContent-Disposition: form-data; name="payload"\r\n\r\n${JSON.stringify(submission(fresh, { name: 'Jane', document: [{ part: 'note' }] }, `http-${crypto.randomUUID()}`, 1696))}\r\n`),
      ...encoder.encode('--b\r\nContent-Disposition: form-data; name="note"; filename="'),
      0xff,
      ...encoder.encode('.txt"\r\nContent-Type: text/plain\r\n\r\nA text file.\n\r\n--b--\r\n'),
    ]);
    const malformed = await form('post', '/_api/headless_forms', 400, { headers: { 'Content-Type': 'multipart/form-data; boundary=b' }, body: raw });
    expect(malformed.code).toBe('invalid_request');
  });

  test('lets a scanner reject a file before it leaves the quarantine', async () => {
    const send = (interaction: Json, values: Json, files: Record<string, File>, action: string, status: number, requestId = `http-${crypto.randomUUID()}`): Promise<Json> => {
      const body = new FormData();
      body.append('payload', JSON.stringify(submission(interaction, values, requestId, 1697, action)));
      for (const [part, file] of Object.entries(files)) {
        body.append(part, file);
      }
      return form('post', '/_api/headless_forms', status, { body });
    };
    const begun = await form('get', '/_api/headless_forms/1697', 200);
    const requestId = `http-${crypto.randomUUID()}`;
    const eicar = new File(['EICAR-STANDARD-ANTIVIRUS-TEST-FILE\n'], 'eicar.txt', { type: 'text/plain' });
    const person = await send(begun, { document: [{ part: 'cv' }] }, { cv: eicar }, 'next', 200, requestId);
    expect(person.definition.step.id).toBe('step-person');
    const other = new File(['Other bytes.\n'], 'eicar.txt', { type: 'text/plain' });
    expect((await send(begun, { document: [{ part: 'cv' }] }, { cv: other }, 'next', 409, requestId)).code).toBe('request_id_conflict');

    const summary = await post(submission(person, { name: 'Jane' }, `http-${crypto.randomUUID()}`, 1697, 'next'), 200);
    expect(summary.definition.summary.map((entry: Json) => [entry.label, entry.value])).toEqual([['Document', 'eicar.txt'], ['Name', 'Jane']]);
    const rejected = await post(submission(summary, {}, `http-${crypto.randomUUID()}`, 1697), 422);
    expect(rejected.definition.step.id).toBe('step-document');
    expect(rejected.fieldErrors.map((error: Json) => [error.path, error.message])).toEqual([[['document'], 'Malware found in document.']]);

    const clean = new File(['A clean CV.\n'], 'cv.txt', { type: 'text/plain' });
    const replaced = await send(rejected, { document: [{ part: 'cv' }] }, { cv: clean }, 'next', 200);
    const again = await post(submission(replaced, { name: 'Jane' }, `http-${crypto.randomUUID()}`, 1697, 'next'), 200);
    const completed = await post(submission(again, {}, `http-${crypto.randomUUID()}`, 1697), 200);
    expect(plain(completed.completion.message)).toBe('Application received.');
  });

  test('rejects other origins, other media types and unsupported forms', async () => {
    const begun = await form('get', '/_api/headless_forms/1600', 200);
    expect((await post(submission(begun, valid, `http-${crypto.randomUUID()}`), 403, { Origin: 'https://evil.example' })).code).toBe('origin_not_allowed');
    expect((await post(submission(begun, valid, `http-${crypto.randomUUID()}`), 415, { 'Content-Type': 'text/plain' })).code).toBe('unsupported_media_type');
    expect((await form('get', '/_api/headless_forms/1617', 501)).code).toBe('unsupported_form_configuration');
  });

  test('allows the demo origin to submit from the browser', async () => {
    const preflight = await fetch(`${base}/_api/headless_forms`, {
      method: 'OPTIONS',
      headers: { Origin: demoOrigin, 'Access-Control-Request-Method': 'POST', 'Access-Control-Request-Headers': 'content-type' },
    });
    expect(preflight.status).toBe(204);
    expect(preflight.headers.get('access-control-allow-origin')).toBe(demoOrigin);
    expect(preflight.headers.get('access-control-allow-headers')).toContain('Content-Type');
  });
});

describe('login', () => {
  // Timeouts of 20 s: recovery waits a random time of up to three seconds per request.

  // One visitor's browser: keeps the cookies of every answer and validates the
  // body against the schema the spec documents for the operation and status.
  class Browser {
    readonly cookies = new Map<string, string>();

    get cookieHeader(): Record<string, string> {
      return { Cookie: [...this.cookies].map(([name, value]) => `${name}=${value}`).join('; ') };
    }

    async send(method: 'get' | 'post', path: string, status: number, init: RequestInit = {}): Promise<Json> {
      const response = await fetch(base + path, { ...init, method: method.toUpperCase(), headers: { ...(init.headers as Record<string, string>), ...this.cookieHeader } });
      for (const cookie of response.headers.getSetCookie()) {
        const [pair, ...attributes] = cookie.split(';');
        const [name, value] = pair.split(/=(.*)/s);
        const removed = value === '' || value === 'deleted' || attributes.some((attribute) => /^\s*max-age=0$/i.test(attribute));
        removed ? this.cookies.delete(name) : this.cookies.set(name, value);
      }
      const text = await response.text();
      expect(response.status, `${path}: ${text.slice(0, 300)}`).toBe(status);
      expect(response.headers.get('cache-control')).toBe('private, no-store');
      const body = JSON.parse(text);
      assertContract(base + path, method, status, 'application/json', body);

      return body;
    }

    login(user: string, pass: string, token: string, status: number): Promise<Json> {
      return this.send('post', '/_api/headless_session', status, { body: new URLSearchParams({ logintype: 'login', user, pass, __RequestToken: token }) });
    }
  }

  test('logs in with the felogin token, opens protected pages and logs out', async () => {
    const browser = new Browser();
    const anonymous = await browser.send('get', '/_api/headless_session', 200);
    expect(anonymous).toMatchObject({ authenticated: false, user: null });
    expect([...browser.cookies.keys()].some((name) => name.includes('typo3nonce_'))).toBe(true);

    const wrong = await browser.login('jane', 'wrong-password', anonymous.loginToken, 401);
    const unknown = await browser.login('nobody', 'correct-password', wrong.loginToken, 401);
    expect({ ...unknown, loginToken: '' }).toEqual({ ...wrong, loginToken: '' });
    expect(browser.cookies.has('fe_typo_user')).toBe(false);

    const session = await browser.login('jane', 'correct-password', unknown.loginToken, 200);
    expect(session).toEqual({ authenticated: true, user: { uid: 10, username: 'jane', name: 'Jane Doe' }, loginToken: null });
    expect(browser.cookies.has('fe_typo_user')).toBe(true);
    expect((await browser.send('get', '/de/_api/headless_session', 200)).user.username).toBe('jane');
    expect((await get('/_api/headless_pages/401', 200, browser.cookieHeader)).title).toBe('Members');

    const sessionCookie = browser.cookieHeader;
    expect(await browser.send('post', '/_api/headless_session', 200, { body: new URLSearchParams({ logintype: 'logout' }) })).toMatchObject({ authenticated: false, user: null });
    expect(browser.cookies.has('fe_typo_user')).toBe(false);
    await get('/_api/headless_pages/401', 404, sessionCookie);
  }, 20000);

  test('a login token works once and only in the browser that fetched it', async () => {
    const browser = new Browser();
    const { loginToken } = await browser.send('get', '/_api/headless_session', 200);
    await new Browser().login('jane', 'correct-password', loginToken, 401);

    await browser.login('jane', 'wrong-password', loginToken, 401);
    await browser.login('jane', 'correct-password', loginToken, 401);

    // A successful login resets TYPO3's login rate limit of this IP address for later runs.
    await browser.login('jane', 'correct-password', (await browser.send('get', '/_api/headless_session', 200)).loginToken, 200);
    await browser.send('post', '/_api/headless_session', 200, { body: new URLSearchParams({ logintype: 'logout' }) });
  }, 20000);

  test('answers every recovery request the same', async () => {
    const browser = new Browser();
    const request = (userIdentifier: string): RequestInit => ({ headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ userIdentifier }) });

    const known = await browser.send('post', '/_api/headless_password_recovery', 202, request('jane'));
    expect(await browser.send('post', '/_api/headless_password_recovery', 202, request('nobody'))).toEqual(known);
    expect((await browser.send('get', '/_api/headless_password_reset?hash=1234567890%7Cabc', 400)).error).toBe('invalid_hash');
  }, 20000);
});

describe('search', () => {
  // The contract over HTTP; the demo's browser checks consume the results of `ddev index-search`.
  // About (section 2) has no indexed page.
  async function search(path: string, status: number): Promise<Json> {
    const response = await fetch(base + path);
    const text = await response.text();
    expect(response.status, `${path}: ${text.slice(0, 300)}`).toBe(status);
    expect(response.headers.get('cache-control')).toBe('private, no-store');
    const body = JSON.parse(text);
    assertContract(base + path, 'get', status, 'application/json', body);

    return body;
  }

  test('answers a bounded query in the request language', async () => {
    expect(await search('/_api/headless_search?q=bicycle%20-helmet&itemsPerPage=5&section=2', 200)).toEqual({
      query: 'bicycle -helmet', words: ['bicycle'], totalItems: 0, page: 1, itemsPerPage: 5, results: [],
    });
    expect((await search('/de/_api/headless_search?q=fahrrad', 200)).words).toEqual(['fahrrad']);
    expect(await search('/_api/headless_search?q=bicycle&itemsPerPage=51', 400)).toEqual({ error: 'invalid_request' });
    expect(await search('/_api/headless_search', 400)).toEqual({ error: 'invalid_request' });
  });
});

describe('sitemap', () => {
  test('lists the same page URLs as JSON and as XML in every language', async () => {
    for (const language of ['', '/de']) {
      const index = await get(`${language}/_api/headless_sitemap`);
      expect(index.sitemaps.map((entry: Json) => `${entry.sitemap}:${entry.page}`)).toEqual(['pages:1']);

      const page = await get(`${language}/_api/headless_sitemap?sitemap=pages`);
      const urls = page.urls.map((url: Json) => url.loc);
      expect(urls).toContain(language === '' ? `${base}/about` : `${base}/de/ueber-uns`);
      expect(urls).not.toContain(`${base}/access/members`);

      const response = await fetch(`${base}${language}/_api/headless_sitemap?sitemap=pages&format=xml`);
      expect(response.status).toBe(200);
      expect(response.headers.get('content-type')).toBe('application/xml; charset=utf-8');
      const xml = await response.text();
      expect([...xml.matchAll(/<loc>([^<]*)<\/loc>/g)].map(([, loc]) => loc.replaceAll('&amp;', '&'))).toEqual(urls);

      const xmlIndex = await (await fetch(`${base}${language}/_api/headless_sitemap?format=xml`)).text();
      expect(xmlIndex).toContain(`<loc>${base}${language}/sitemap.xml?sitemap=pages&amp;page=1</loc>`);
    }
  });

  test('rejects invalid parameters and unknown sitemaps', async () => {
    await get('/_api/headless_sitemap?format=json', 400);
    await get('/_api/headless_sitemap?sitemap=news', 404);
  });
});

describe('markdown', () => {
  /** GET a page as Markdown and assert it matches the spec of its site. */
  async function markdown(path: string): Promise<string> {
    const response = await fetch(base + path);
    const text = await response.text();
    expect(response.status, `${path}: ${text.slice(0, 300)}`).toBe(200);
    expect(response.headers.get('content-type')).toBe('text/markdown; charset=utf-8');
    expect(response.headers.has('x-tca-api-cache')).toBe(false);
    assertContract(base + path, 'get', 200, 'text/markdown', text);

    return text;
  }

  test('writes a page by uid and by path in every language', async () => {
    const page = await markdown('/_api/headless_markdown/900');
    expect(page.startsWith('# Content types\n\n## Raw HTML\n\n## Text and picture\n\nPicture text\n\n![A picture](')).toBe(true);
    expect(await markdown('/_api/headless_markdown?path=/content-types')).toBe(page);
    expect((await markdown('/de/_api/headless_markdown/900')).startsWith('# Inhaltstypen\n')).toBe(true);
    expect(await markdown('/grid/_api/headless_markdown/5000')).toContain('## Columns\n\n## Left first\n\nLeft\n\n## Nested section\n\n## Deep divider\n');
  });

  test('answers what headless_pages does not serve with its Hydra error', async () => {
    await get('/_api/headless_markdown/999', 404);
    await get('/_api/headless_markdown?path=/missing', 404);
    await get('/de/_api/headless_markdown?path=/about', 404);
    await get('/_api/headless_markdown', 400);
  });
});

describe('llms', () => {
  /** GET the llms.txt and assert it matches the spec of its site. */
  async function llms(path: string): Promise<string> {
    const response = await fetch(base + path);
    const text = await response.text();
    expect(response.status, `${path}: ${text.slice(0, 300)}`).toBe(200);
    expect(response.headers.get('content-type')).toBe('text/markdown; charset=utf-8');
    expect(response.headers.has('x-tca-api-cache')).toBe(false);
    assertContract(base + path, 'get', 200, 'text/markdown', text);

    return text;
  }

  test('lists the pages of the pages sitemap, with full=1 with their Markdown, in every language', async () => {
    for (const language of ['', '/de']) {
      const sitemap = await (await fetch(`${base}${language}/_api/headless_sitemap?sitemap=pages`)).json();
      const urls: string[] = sitemap.urls.map((url: { loc: string }) => url.loc);
      const index = await llms(`${language}/_api/headless_llms`);
      const listed = [...index.matchAll(/^- \[.*\]\((\S+)\)(?:: .*)?$/gm)].map((match) => match[1]).filter((url) => !url.includes('/_api/'));
      expect(listed).toEqual(urls);

      const full = await llms(`${language}/_api/headless_llms?full=1`);
      const page = await (await fetch(`${base}${language}/_api/headless_markdown?path=/`)).text();
      expect(full).toContain(`### [${page.split('\n')[0].slice(2)}](${urls[0]})\n\n${page}`);
    }
  }, 30000);

  test('answers an invalid full with its Hydra error', async () => {
    await get('/_api/headless_llms?full=yes', 400);
  });
});

describe('bootstrap', () => {
  test('answers the site, its languages, its navigation and its listed settings in every language', async () => {
    for (const language of ['', '/de']) {
      const bootstrap = await get(`${language}/_api/headless_bootstrap`);

      expect(Object.keys(bootstrap)).toEqual(['site', 'languages', 'navigations', 'settings']);
      expect(bootstrap.site).toEqual({ identifier: 'main', rootPageId: 1, websiteTitle: null, frontendBase: `${base}/` });
      expect(bootstrap.languages.slice(0, 2).map((siteLanguage: Json) => [siteLanguage.navigationTitle, siteLanguage.base])).toEqual([['English', `${base}/`], ['Deutsch', `${base}/de/`]]);
      expect(bootstrap.navigations.main).toEqual(await get(`${language}/_api/headless_navigation/1`));
      expect(bootstrap.settings).toEqual({ 'tca_api_headless.navigation.maxDepth': 3 });
    }
    // The site root is not translated to French.
    expect((await get('/fr/_api/headless_bootstrap')).navigations.main).toBeNull();
  });
});
