// The public extension points consumed by the built demo (dist/), against the
// fixture site "calendar" (headless_calendar) and the media page of the main
// site (headless_media) of `ddev init-typo3`.
//
//   TYPO3_BASE_URL  TYPO3 site (default http://tca-api-headless.ddev.site)
//   FE_SESSION      value of a frontend session cookie of the fixture user
//                   "member": ddev fe-session member
import { afterAll, beforeAll, describe, expect, test } from 'bun:test';
import type { Subprocess } from 'bun';
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { typo3Origin } from '../src/lib/api';

const port = 4407;
const demo = `http://127.0.0.1:${port}`;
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

async function render(path: string, withSession = false): Promise<{ status: number; html: string }> {
  const response = await fetch(demo + path, { headers: withSession ? { Cookie: `fe_typo_user=${session}` } : {} });

  return { status: response.status, html: await response.text() };
}

function ddev(...command: string[]): string {
  return execFileSync('ddev', command, { encoding: 'utf8' }).trim();
}

// Checks that change records do so in the DDEV project of this repository: it
// must be the TYPO3 the demo reads.
function expectDdevServesTheDemo() {
  expect(new URL(ddev('exec', 'printenv', 'DDEV_PRIMARY_URL')).origin).toBe(typo3Origin);
}

describe('own resource and domain plugins', () => {
  test('a content type embeds the events and the event list plugin shows them', async () => {
    const home = await render('/calendar/');
    expect(home.status).toBe(200);
    expect(home.html).toContain('<h2>Upcoming</h2>');
    expect(home.html).toContain('<h3><a href="/calendar/event/concert">Concert</a></h3>');
    // Categories embedded with their parents, like on pages and content.
    expect(home.html).toContain('<li>Music &lt; Culture</li>');

    const list = await render('/calendar/calendar');
    expect(list.status).toBe(200);
    expect(list.html).toContain('<p>Events per page: 10</p>');
    expect(list.html).toContain('<h3><a href="/calendar/event/concert">Concert</a></h3>');
    for (const html of [home.html, list.html]) {
      expect(html).not.toContain('Members&#39; evening');
      expect(html).not.toContain('Rehearsal');
      expect(html).not.toContain('Festival');
    }
  });

  test.skipIf(session === '')('the event list pages by the size of its FlexForm and the page of its route', async () => {
    expectDdevServesTheDemo();
    const flexForm = ddev('mysql', '-N', '-e', 'SELECT pi_flexform FROM tt_content WHERE uid = 1901');
    const events = async (path: string) => [...(await render(path, true)).html.matchAll(/<h3><a href="[^"]+">([^<]+)<\/a><\/h3>/g)].map(([, title]) => title);
    try {
      ddev('mysql', '-e', "UPDATE tt_content SET pi_flexform = REPLACE(pi_flexform, '<value index=\"vDEF\">10</value>', '<value index=\"vDEF\">1</value>') WHERE uid = 1901");
      expect((await render('/calendar/calendar', true)).html).toContain('<p>Events per page: 1</p>');
      expect(await events('/calendar/calendar')).toEqual(['Concert']);
      expect(await events('/calendar/calendar/page-2')).toEqual(['Members&#39; evening']);
    } finally {
      ddev('mysql', '-e', `UPDATE tt_content SET pi_flexform = '${flexForm.replaceAll("'", "''")}' WHERE uid = 1901`);
    }
  });

  test('the detail URL renders the event of its route with the title of the title provider and the processed columns', async () => {
    const { status, html } = await render('/calendar/event/concert');
    expect(status).toBe(200);
    // The page is "Event"; the title provider of the fixture titles it by the event of the route.
    expect(html).toContain('<title>Concert</title>');
    expect(html).toContain('<h1>Concert</h1>');
    // LinkProcessor
    expect(html).toContain('<a href="https://example.org/concert" target="_blank" title="Tickets">Tickets</a>');
    // RichTextProcessor, its page link staying inside the demo
    expect(html).toContain('Tickets at the <a href="/calendar/">box office</a>.');
    // ResponsiveImageProcessor
    expect(html).toMatch(/<source type="image\/webp" srcset="[^"]*\/fileadmin\/_processed_\/[^"]+\.webp 640w,/);
    expect(html).toMatch(/<img src="[^"]*\/fileadmin\/_processed_\/[^"]+\.jpg" alt="Concert in the park" width="2560" height="1707"/);
  });

  test('the resource decides who sees the event of a detail URL', async () => {
    expect((await render('/calendar/event/members-evening')).status).toBe(404);
    for (const slug of ['rehearsal', 'festival', 'missing']) {
      expect((await render(`/calendar/event/${slug}`)).status).toBe(404);
    }
  });

  test.skipIf(session === '')('a member sees the members-only event in the list and on its detail URL', async () => {
    const detail = await render('/calendar/event/members-evening', true);
    expect(detail.status).toBe(200);
    expect(detail.html).toContain('<title>Members&#39; evening</title>');
    expect(detail.html).toContain('Hall');
    expect((await render('/calendar/calendar', true)).html).toContain('<h3><a href="/calendar/event/members-evening">Members&#39; evening</a></h3>');
  });
});

describe('record sitemap', () => {
  async function locations(path: string): Promise<string[]> {
    const response = await fetch(demo + path);
    expect(response.status).toBe(200);
    const xml = await response.text();

    return [...xml.matchAll(/<loc>([^<]*)<\/loc>/g)].map(([, loc]) => {
      const url = new URL(loc.replaceAll('&amp;', '&'));
      return url.pathname + url.search;
    });
  }

  test('the index leads to the pages and the events, each of which renders', async () => {
    const sitemaps = await locations('/calendar/sitemap.xml');
    expect(sitemaps).toEqual(['/calendar/sitemap.xml?sitemap=pages&page=1', '/calendar/sitemap.xml?sitemap=events&page=1']);
    const pages = await locations(sitemaps[0]);
    const events = await locations(sitemaps[1]);
    // The detail pages themselves are no_index: without the event of a route they have nothing to show.
    expect(pages).toEqual(['/calendar/', '/calendar/calendar']);
    expect(events).toEqual(['/calendar/event/concert']);
    for (const path of [...pages, ...events]) {
      expect(`${path}: ${(await fetch(demo + path)).status}`).toBe(`${path}: 200`);
    }
  });
});

describe('online media provider and video poster', () => {
  test('a Dailymotion video plays through its provider, local videos get their poster', async () => {
    const { status, html } = await render('/media');
    expect(status).toBe(200);
    expect(html).toContain('data-embed="https://geo.dailymotion.com/player.html?video=x8abcd1"');
    expect(html).toContain('Load the player of dailymotion');
    expect(html).toMatch(/<video controls autoplay muted poster="[^"]*\/fileadmin\/_processed_\/[^"]+\/csm_clip_[^"]+\.jpg"/);
  });
});

describe('freshness of the own resource', () => {
  // The calendar site caches its responses during this check only.
  const siteSettings = new URL('../../config/sites/calendar/settings.yaml', import.meta.url);

  function setSiteSettings(yaml: string) {
    writeFileSync(siteSettings, yaml);
    ddev('exec', 'vendor/bin/typo3', 'cache:flush');
  }

  async function titles(): Promise<string[]> {
    const detail = (await render('/calendar/event/concert')).html;

    return [
      detail.match(/<title>([^<]*)<\/title>/)?.[1] ?? '',
      detail.match(/<h1>([^<]*)<\/h1>/)?.[1] ?? '',
      (await render('/calendar/calendar')).html.match(/<h3><a href="\/calendar\/event\/concert">([^<]*)<\/a><\/h3>/)?.[1] ?? '',
      (await render('/calendar/')).html.match(/<h3><a href="\/calendar\/event\/concert">([^<]*)<\/a><\/h3>/)?.[1] ?? '',
    ];
  }

  test('an editor saving the event refreshes its detail URL, the list and the page that embeds it', async () => {
    expectDdevServesTheDemo();
    const settings = readFileSync(siteSettings, 'utf8');
    try {
      setSiteSettings(settings.replace(/^tca_api_headless:\n/m, 'tca_api_headless:\n  cache:\n    enabled: true\n'));
      expect(await titles()).toEqual(['Concert', 'Concert', 'Concert', 'Concert']);
      try {
        // A change behind TYPO3's back stays unseen: the responses are cached.
        ddev('mysql', '-e', "UPDATE tx_headlesscalendar_event SET title = 'Unseen' WHERE uid = 1900");
        expect(await titles()).toEqual(['Concert', 'Concert', 'Concert', 'Concert']);

        ddev('edit-record', 'tx_headlesscalendar_event', '1900', 'title', 'Open-air concert');
        expect(await titles()).toEqual(['Open-air concert', 'Open-air concert', 'Open-air concert', 'Open-air concert']);
      } finally {
        ddev('edit-record', 'tx_headlesscalendar_event', '1900', 'title', 'Concert');
      }
    } finally {
      setSiteSettings(settings);
    }
  }, 60_000);
});
