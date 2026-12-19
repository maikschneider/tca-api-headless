// The page profiles of the built demo (dist/) against the TYPO3 sites of
// `ddev init-typo3`: every core menu content element, the presentation of the
// navigation, every language mode of the site, file links and collections, and
// the nested containers of the site "grid".
//
//   TYPO3_BASE_URL  TYPO3 site (default http://tca-api-headless.ddev.site)
//   BE_SESSION      value of a backend session cookie of an administrator:
//                   ddev be-session admin
//   FE_SESSION      value of a frontend session cookie of the fixture user
//                   "member": ddev fe-session member
import { afterAll, beforeAll, describe, expect, test } from 'bun:test';
import type { Subprocess } from 'bun';
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { typo3Origin } from '../src/lib/api';

const port = 4408;
const demo = `http://127.0.0.1:${port}`;
const backendSession = process.env.BE_SESSION ?? '';
const session = process.env.FE_SESSION ?? '';
let server: Subprocess;

beforeAll(async () => {
  server = Bun.spawn(['node', 'dist/server/entry.mjs'], {
    cwd: `${import.meta.dir}/..`,
    env: { ...process.env, HOST: '127.0.0.1', PORT: String(port) },
    stdout: 'inherit',
    stderr: 'inherit',
  });
  for (let attempt = 0; attempt < 50; attempt++) {
    try {
      await fetch(demo);
      return;
    } catch {
      await Bun.sleep(100);
    }
  }
  throw new Error('The demo did not start');
});

afterAll(() => server?.kill());

async function render(path: string, cookie?: string): Promise<{ status: number; html: string }> {
  const response = await fetch(demo + path, { headers: cookie === undefined ? {} : { Cookie: cookie } });

  return { status: response.status, html: await response.text() };
}

function ddev(...command: string[]): string {
  return execFileSync('ddev', command, { encoding: 'utf8' }).trim();
}

// Checks that change the site do so in the DDEV project of this repository: it
// must be the TYPO3 the demo reads.
function expectDdevServesTheDemo() {
  expect(new URL(ddev('exec', 'printenv', 'DDEV_PRIMARY_URL')).origin).toBe(typo3Origin);
}

// The entries of a list as "title=href", nested lists in parentheses.
function entries(html: string): string {
  return [...html.matchAll(/<(a|span)(?: href="([^"]*)")?[^>]*>([^<]*)<\/\1>|<(\/?)ul>/g)]
    .map(([, , href, text, closing]) => (closing === undefined ? (href === undefined ? text : `${text}=${href}`) : closing === '/' ? ')' : '('))
    .join(' ');
}

describe('menu content elements', () => {
  // Every menu of the page by its CType, in the order of the page.
  async function menus(path: string): Promise<[string, string][]> {
    const { status, html } = await render(path);
    expect(status).toBe(200);

    return [...html.matchAll(/<nav class="block menu" data-ctype="([^"]+)"[^>]*>(.*?)<\/nav>/gs)].map(([, ctype, menu]) => [ctype, entries(menu)]);
  }

  test('every core menu renders its pages or content elements, a shortcut its menu', async () => {
    const all = await menus('/menus');
    const sitemap = all.find(([ctype]) => ctype === 'menu_sitemap')?.[1] ?? '';
    const recentlyUpdated = all.find(([ctype]) => ctype === 'menu_recently_updated')?.[1];

    expect(all.map(([ctype]) => ctype)).toEqual([
      'menu_pages',
      'menu_subpages',
      'menu_abstract',
      'menu_sitemap',
      'menu_sitemap_pages',
      'menu_section',
      'menu_section_pages',
      'menu_recently_updated',
      'menu_related_pages',
      'menu_categorized_pages',
      'menu_categorized_content',
      // The shortcut to the first menu; a menu type outside the catalog is left out.
      'menu_pages',
    ]);
    expect(all.filter(([ctype]) => !['menu_sitemap', 'menu_recently_updated'].includes(ctype))).toEqual([
      // The selected pages in their order; hidden, members-only, folder and spacer are left out, a shortcut links to its target.
      ['menu_pages', '( Beta nav=/menus/beta Alpha=/menus/alpha To alpha=/menus/alpha Untranslated=/menus/untranslated )'],
      ['menu_subpages', '( Alpha=/menus/alpha Beta nav=/menus/beta To alpha=/menus/alpha Untranslated=/menus/untranslated Not searchable=/menus/not-searchable Old=/menus/old )'],
      ['menu_abstract', '( Alpha=/menus/alpha Beta nav=/menus/beta To alpha=/menus/alpha Untranslated=/menus/untranslated Not searchable=/menus/not-searchable Old=/menus/old )'],
      ['menu_sitemap_pages', '( Alpha child=/menus/alpha/child ( Alpha grandchild=/menus/alpha/child/grandchild ) In folder=/menus/folder/in-folder )'],
      ['menu_section', '( Menus=/menus ( Pages=/menus#c6100 Sections=/menus#c6105 ) )'],
      ['menu_section_pages', '( Alpha=/menus/alpha ( Alpha section=/menus/alpha#c6120 Alpha untranslated section=/menus/alpha#c6122 Other category=/menus/alpha#c6142 ) Beta nav=/menus/beta ( Beta section=/menus/beta#c6130 ) To alpha=/menus/alpha Untranslated=/menus/untranslated Not searchable=/menus/not-searchable Old=/menus/old )'],
      ['menu_related_pages', '( Alpha=/menus/alpha Beta nav=/menus/beta In folder=/menus/folder/in-folder Old=/menus/old )'],
      ['menu_categorized_pages', '( Alpha=/menus/alpha Beta nav=/menus/beta Untranslated=/menus/untranslated )'],
      ['menu_categorized_content', '( Below a hidden page=/menus/hidden/below-hidden#c6191 Beta section=/menus/beta#c6130 Alpha section=/menus/alpha#c6120 )'],
      ['menu_pages', '( Beta nav=/menus/beta Alpha=/menus/alpha To alpha=/menus/alpha Untranslated=/menus/untranslated )'],
    ]);
    expect(abstract(await render('/menus'))).toEqual(['About alpha']);
    // The whole page tree of the site, below each page its subpages.
    expect(sitemap).toContain(' Section=/section ( Section child=/section/child Numbered=/section/numbered ) ');
    expect(sitemap).toContain(' Menus=/menus ( Alpha=/menus/alpha ( Alpha child=/menus/alpha/child ( Alpha grandchild=/menus/alpha/child/grandchild ) ) Beta nav=/menus/beta ');
    for (const left of ['Hidden', 'Members', 'Spacer', 'Hidden in menu']) {
      expect(sitemap).not.toContain(` ${left}=`);
    }
    // The fixture's pages changed in the last week of 2029: until then they are recently updated, the latest first.
    if (Date.now() < Date.parse('2030-01-07')) {
      expect(recentlyUpdated).toBe('( To alpha=/menus/alpha Untranslated=/menus/untranslated In folder=/menus/folder/in-folder Alpha child=/menus/alpha/child Alpha grandchild=/menus/alpha/child/grandchild Alpha=/menus/alpha Beta nav=/menus/beta Menus=/menus Old=/menus/old )');
    }
  });

  test('menus of a connected translation list the translated pages and sections', async () => {
    const all = Object.fromEntries((await menus('/de/menues')).slice(0, -1));

    expect(all.menu_pages).toBe('( Beta Navi=/de/menues/beta Alpha DE=/de/menues/alpha Im Menü versteckt=/de/menues/im-menue-versteckt Zu Alpha=/de/menues/alpha )');
    expect(all.menu_section_pages).toBe('( Alpha DE=/de/menues/alpha ( Alpha Abschnitt=/de/menues/alpha#c6120 ) Beta Navi=/de/menues/beta ( Beta Abschnitt=/de/menues/beta#c6130 ) Im Menü versteckt=/de/menues/im-menue-versteckt Zu Alpha=/de/menues/alpha Nicht durchsuchbar=/de/menues/nicht-durchsuchbar Alt=/de/menues/alt )');
    expect(all.menu_categorized_content).toBe('( Beta Abschnitt=/de/menues/beta#c6130 Alpha Abschnitt=/de/menues/alpha#c6120 )');
  });

  function abstract({ html }: { html: string }): string[] {
    const menu = html.match(/<nav class="block menu" data-ctype="menu_abstract".*?<\/nav>/s)?.[0] ?? '';

    return [...menu.matchAll(/<p>([^<]*)<\/p>/g)].map(([, text]) => text);
  }
});

describe('navigation presentation', () => {
  // The entries below "Presentation" in the main navigation, with the marker of subpages.
  async function presentation(path = '/presentation'): Promise<string[]> {
    const { html } = await render(path);
    const navigation = html.match(/<nav aria-label="Main">(.*?)<\/nav>/s)?.[1] ?? '';
    const entry = navigation.match(/<li class="has-subpages"><a href="\/presentation"[^>]*>Presentation<\/a><ul>(.*?)<\/ul><\/li>/s)?.[1] ?? '';

    return [...entry.matchAll(/<li( class="has-subpages")?>(.*?)<\/li>/gs)].map(([, marked, markup]) => `${entries(markup)}${marked ? ' [has subpages]' : ''}`);
  }

  test('pages with subpages beyond the depth of the navigation are marked, pages with only left-out subpages not', async () => {
    expect(await presentation()).toEqual([
      'With subpages=/presentation/with-subpages [has subpages]',
      'Only left-out subpages=/presentation/only-left-out-subpages',
      'Only a spacer below=/presentation/only-a-spacer-below',
      'Untranslated subpage=/presentation/untranslated-subpage [has subpages]',
      'Leaf=/presentation/leaf',
      'To the spacer',
    ]);
  });

  test('with the setting, spacers are entries without link that count as subpages', async () => {
    expectDdevServesTheDemo();
    const siteSettings = new URL('../../config/sites/main/settings.yaml', import.meta.url);
    const settings = readFileSync(siteSettings, 'utf8');
    try {
      writeFileSync(siteSettings, settings.replace('    maxDepth: 3\n', '    maxDepth: 3\n    spacers: true\n'));
      ddev('exec', 'vendor/bin/typo3', 'cache:flush');

      expect(await presentation()).toEqual([
        'With subpages=/presentation/with-subpages [has subpages]',
        'Only left-out subpages=/presentation/only-left-out-subpages',
        'Spacer [has subpages]',
        'Only a spacer below=/presentation/only-a-spacer-below [has subpages]',
        'Untranslated subpage=/presentation/untranslated-subpage [has subpages]',
        'Leaf=/presentation/leaf',
        'To the spacer',
      ]);
      // A page below a spacer is a page like any other.
      expect((await render('/presentation/spacer/below')).html).toContain('<h1>Below spacer</h1>');
    } finally {
      writeFileSync(siteSettings, settings);
      ddev('exec', 'vendor/bin/typo3', 'cache:flush');
    }
  }, 30_000);

  test('a translation marks the subpages it has in its language', async () => {
    const { html } = await render('/de/darstellung');
    const navigation = html.match(/<nav aria-label="Main">(.*?)<\/nav>/s)?.[1] ?? '';

    expect(navigation).toContain('<li class="has-subpages"><a href="/de/darstellung/mit-unterseiten">Mit Unterseiten</a></li>');
    // Its subpage has no German translation.
    expect(navigation).toContain('<li><a href="/de/darstellung/unuebersetzte-unterseite">Unübersetzte Unterseite</a></li>');
  });
});

describe('language modes', () => {
  // The headers of the content of a page by region.
  function regions(html: string): Record<string, string[]> {
    return Object.fromEntries(
      [...html.matchAll(/<div class="region" data-region="([^"]+)">(.*?)(?=<div class="region"|<\/main>)/gs)].map(([, region, markup]) => [
        region,
        [...markup.matchAll(/<div id="c\d+"><(?:section|nav|div)[^>]*>\s*<h2>([^<]*)<\/h2>/g)].map(([, header]) => header),
      ]),
    );
  }

  test('free mode without fallback renders the content of the language as it is, and only translated pages', async () => {
    const free = await render('/fr/libre');
    expect(free.status).toBe(200);
    expect(free.html).toContain('<html lang="fr">');
    expect(free.html).toContain('<h1>Libre</h1>');
    // By the sorting of the French content, not connected to the default language; hidden and members-only content left out.
    expect(regions(free.html)).toEqual({ main: ['Brut', 'Premier', 'All languages', 'Deuxième', 'Média'], left: ['À gauche'] });
    expect((await render('/fr/libre/enfant')).html).toContain('<h1>Enfant</h1>');

    const untranslated = await render('/fr/free/untranslated');
    expect(untranslated.status).toBe(404);
    expect(untranslated.html).toContain('<h1>Page introuvable</h1>');
  });

  test('free mode with a fallback and fallback mode render untranslated pages with the default content', async () => {
    for (const prefix of ['/es', '/it']) {
      const { status, html } = await render(`${prefix}/free`);
      expect(status).toBe(200);
      expect(html).toContain('<h1>Free</h1>');
      expect(regions(html).main).toEqual(['First', 'Second', 'All languages', 'Media']);
      expect(html).toContain(`<a href="${prefix}/free/untranslated">Untranslated child</a>`);
    }
  });
});

describe('file links and collections', () => {
  // The files of each file links element of a page: its header and the link texts.
  async function files(path: string): Promise<Record<string, string[]>> {
    const { status, html } = await render(path);
    expect(status).toBe(200);

    return Object.fromEntries(
      [...html.matchAll(/<section class="block"><h2>([^<]*)<\/h2><ul>(.*?)<\/ul><\/section>/gs)].map(([, header, list]) => [
        header,
        [...list.matchAll(/<a href="([^"]*)"[^>]*>([^<]*)<\/a>/g)].map(([, href, text]) => `${text}=${href.replace(`${typo3Origin}/fileadmin/`, '')}`),
      ]),
    );
  }

  test('file links keep their order or the sorting of the element', async () => {
    const links = await files('/file-links');

    expect(links['As referenced']).toEqual(['Gamma=file-links/notes.txt', 'beta=file-links/file10.pdf', 'delta=file-links/archive.zip', 'Alpha=file-links/File9.jpg']);
    expect(links['By name']).toEqual(['delta=file-links/archive.zip', 'Alpha=file-links/File9.jpg', 'beta=file-links/file10.pdf', 'Gamma=file-links/notes.txt']);
    expect(links['By name descending']).toEqual(['Gamma=file-links/notes.txt', 'beta=file-links/file10.pdf', 'Alpha=file-links/File9.jpg', 'delta=file-links/archive.zip']);
    expect(links['By size descending']).toEqual(['Gamma=file-links/notes.txt', 'beta=file-links/file10.pdf', 'Alpha=file-links/File9.jpg', 'delta=file-links/archive.zip']);
    expect(links['By title']).toEqual(['Alpha=file-links/File9.jpg', 'beta=file-links/file10.pdf', 'delta=file-links/archive.zip', 'Gamma=file-links/notes.txt']);
    // The rendered links lead to the files.
    for (const entry of links['As referenced']) {
      expect((await fetch(`${typo3Origin}/fileadmin/${entry.split('=')[1]}`)).status).toBe(200);
    }
  });

  test('collections list their files: static ones in order, folders also recursively, categories', async () => {
    const collections = await files('/file-collections');

    // The static collection's reference titles its second file.
    expect(collections.Static).toEqual(['beta.txt=file-collections/static/beta.txt', 'Zeta=file-collections/static/alpha.pdf']);
    expect(collections.Folder).toEqual(['charlie.txt=file-collections/folder/charlie.txt']);
    expect(collections['Recursive folder'].toSorted()).toEqual(['charlie.txt=file-collections/folder/charlie.txt', 'echo.txt=file-collections/folder/sub/echo.txt']);
    expect(collections.Category.toSorted()).toEqual(['Gamma=file-collections/static/gamma.jpg', 'epsilon.txt=file-collections/static/epsilon.txt']);
    expect((await files('/de/dateisammlungen')).Kategorie.toSorted()).toEqual(['Gamma DE=file-collections/static/gamma.jpg', 'epsilon.txt=file-collections/static/epsilon.txt']);
    for (const entry of [...collections.Static, ...collections['Recursive folder']]) {
      expect((await fetch(`${typo3Origin}/fileadmin/${entry.split('=')[1]}`)).status).toBe(200);
    }
  });

  test('referenced files and collections are sorted together; restricted collections list nothing', async () => {
    const collections = await files('/more-file-collections');

    expect(collections['Mixed by name descending']).toEqual([
      'Gamma=file-collections/static/gamma.jpg',
      'epsilon.txt=file-collections/static/epsilon.txt',
      'charlie.txt=file-collections/folder/charlie.txt',
      'beta.txt=file-collections/static/beta.txt',
      'Zeta=file-collections/static/alpha.pdf',
    ]);
    // Hidden, scheduled, missing and private collections.
    expect(collections.Restricted).toEqual([]);
  });
});

describe('nested containers', () => {
  // The headers of the content of a grid page, the regions of a container indented below it.
  function outline(html: string): string[] {
    const main = html.match(/<main>(.*)<\/main>/s)?.[1] ?? '';
    const lines: string[] = [];
    // Per open element: whether it is a region of a container.
    const open: boolean[] = [];
    for (const [, tag, attributes, closing, header] of main.matchAll(/<(div|section)([^>]*)>|<\/(div|section)>|<h2>([^<]*)<\/h2>/g)) {
      const indent = '  '.repeat(open.filter(Boolean).length);
      if (tag !== undefined) {
        const region = attributes.match(/class="container-region" data-region="([^"]+)"/)?.[1];
        if (region !== undefined) {
          lines.push(`${indent}[${region}]`);
        }
        open.push(region !== undefined);
      } else if (closing !== undefined) {
        open.pop();
      } else {
        lines.push(`${indent}${header}`);
      }
    }

    return lines;
  }

  test('containers render their children by region, at any depth, also through shortcuts', async () => {
    const { status, html } = await render('/grid/');
    expect(status).toBe(200);

    // Hidden, members-only and stray children are left out; a shortcut to a
    // container on another page brings its children along; a container that
    // refers to itself through a shortcut is not repeated.
    expect(outline(html)).toEqual([
      'Intro',
      'Columns',
      '[left]',
      '  Left first',
      '  Nested section',
      '  [210]',
      '    Deep divider',
      '    Deep text',
      '  Left second',
      '[right]',
      '  Right',
      'Stored section',
      '[210]',
      '  Stored text',
      'Looping',
      '[210]',
    ]);
  });

  test('containers of translations: connected children in German, its own children in French free mode', async () => {
    expect(outline((await render('/grid/de/')).html)).toEqual(['Einleitung', 'Spalten', '[left]', '  Links zuerst', '[right]', '  Rechts']);
    expect(outline((await render('/grid/fr/')).html)).toEqual(['Introduction', 'Colonnes', '[left]', '  Gauche', '[right]', '  Droite']);
  });

  test.skipIf(session === '')('a member also sees the members-only child, privately', async () => {
    const response = await fetch(`${demo}/grid/`, { headers: { Cookie: `fe_typo_user=${session}` } });

    expect(outline(await response.text()).slice(9, 12)).toEqual(['[right]', '  Right', '  Members only']);
    expect(response.headers.get('cache-control')).toBe('private, no-store');
  });

  test.skipIf(backendSession === '')('an editor previews the containers of a workspace, visitors keep the live ones', async () => {
    expectDdevServesTheDemo();
    const live = outline((await render('/grid/')).html);
    const selected = ddev('mysql', '-N', '-e', "SELECT workspace_id FROM be_users WHERE username = 'admin'");
    // The workspace the editor works in, as the backend's workspace selector sets it.
    ddev('mysql', '-e', "UPDATE be_users SET workspace_id = 2 WHERE username = 'admin'");
    try {
      const preview = outline((await render('/grid/', `be_typo_user=${backendSession}`)).html);
      // A child changed, one added and one moved out of the container to the
      // page; the preview shows hidden content too.
      expect(preview).toEqual([
        'Intro',
        'Columns',
        '[left]',
        '  Left first changed',
        '  Nested section',
        '  [210]',
        '    Deep divider',
        '    Deep text',
        '  Left second',
        '[right]',
        '  Hidden child',
        '  New in workspace',
        'Stored section',
        '[210]',
        '  Stored text',
        'Right moved out',
        'Looping',
        '[210]',
      ]);
      expect(outline((await render('/grid/')).html)).toEqual(live);
    } finally {
      ddev('mysql', '-e', `UPDATE be_users SET workspace_id = ${Number(selected)} WHERE username = 'admin'`);
    }
  });
});
