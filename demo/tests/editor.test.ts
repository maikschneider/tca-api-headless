// Editor workflows against the built demo (dist/) and the TYPO3 site of
// `ddev init-typo3`, with the response cache of the site on: a workspace
// change previewed through the backend's View link and published, and the
// freshness of cached pages after editors save, hide or flush.
//
//   TYPO3_BASE_URL  TYPO3 site (default http://tca-api-headless.ddev.site)
//   BE_SESSION      value of a backend session cookie of an administrator:
//                   ddev be-session admin
import { afterAll, beforeAll, describe, expect, test } from 'bun:test';
import type { Subprocess } from 'bun';
import { execFileSync } from 'node:child_process';
import { readFileSync, writeFileSync } from 'node:fs';
import { typo3Origin } from '../src/lib/api';

const port = 4409;
const demo = `http://127.0.0.1:${port}`;
const backendSession = process.env.BE_SESSION ?? '';
// The workspace of sys_workspace.csv, nobody else's work.
const workspace = '3';
let server: Subprocess;

function ddev(...command: string[]): string {
  return execFileSync('ddev', command, { encoding: 'utf8' }).trim();
}

// The responses of the site are cached during these checks only; for the
// backend's View to open the demo, its frontend base is the demo during the
// workspace check.
const siteSettings = new URL('../../config/sites/main/settings.yaml', import.meta.url);
const settings = readFileSync(siteSettings, 'utf8');
const cachedSettings = settings.replace(/^tca_api_headless:\n/m, 'tca_api_headless:\n  cache:\n    enabled: true\n');

function setSiteSettings(yaml: string) {
  writeFileSync(siteSettings, yaml);
  ddev('exec', 'vendor/bin/typo3', 'cache:flush');
}

beforeAll(async () => {
  // Every check here changes records: they must be the TYPO3 the demo reads.
  expect(new URL(ddev('exec', 'printenv', 'DDEV_PRIMARY_URL')).origin).toBe(typo3Origin);
  setSiteSettings(cachedSettings);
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
}, 30_000);

afterAll(() => {
  server?.kill();
  setSiteSettings(settings);
}, 30_000);

async function render(url: string, cookie?: string): Promise<{ status: number; html: string; cacheControl: string | null }> {
  const response = await fetch(url.startsWith('http') ? url : demo + url, { headers: cookie === undefined ? {} : { Cookie: cookie } });

  return { status: response.status, html: await response.text(), cacheControl: response.headers.get('cache-control') };
}

// The header of the content element of /section (tt_content 225), and the
// title of that page in the navigation of /about.
async function sectionHeader(cookie?: string): Promise<string> {
  return (await render('/section', cookie)).html.match(/<div id="c225"><section class="block"><h2>([^<]*)<\/h2>/)?.[1] ?? '';
}

async function navigationTitle(): Promise<string> {
  return (await render('/about')).html.match(/<a href="\/section"[^>]*>([^<]*)<\/a>/)?.[1] ?? '';
}

describe('workspace', () => {
  test.skipIf(backendSession === '')('an editor previews a workspace change through the View link of the backend, visitors see it once it is published', async () => {
    const cookie = `be_typo_user=${backendSession}`;
    const drafts = () => ddev('mysql', '-N', '-e', `SELECT (SELECT COUNT(*) FROM tt_content WHERE t3ver_wsid = ${workspace}) + (SELECT COUNT(*) FROM pages WHERE t3ver_wsid = ${workspace})`);
    // Publishing publishes the whole workspace: it must hold this check's change only.
    expect(drafts()).toBe('0');
    const selected = ddev('mysql', '-N', '-e', "SELECT workspace_id FROM be_users WHERE username = 'admin'");
    try {
      setSiteSettings(cachedSettings.replace(/^tca_api_headless:\n/m, `tca_api_headless:\n  frontendBase: '${demo}/'\n`));
      expect(await sectionHeader()).toBe('Section content');
      ddev('edit-record', `--workspace=${workspace}`, 'tt_content', '225', 'header', 'Section draft');
      // The editor works in the workspace, as the backend's workspace selector sets it.
      ddev('mysql', '-e', `UPDATE be_users SET workspace_id = ${workspace} WHERE username = 'admin'`);

      // The View of the page in the workspace opens the demo, not the backend's preview module.
      const view = ddev('view-link', '5', workspace);
      expect(view).toBe(`${demo}/section`);
      const preview = await render(view, cookie);
      expect(preview.html).toMatch(/<div id="c225"><section class="block"><h2>Section draft<\/h2>/);
      expect(preview.cacheControl).toBe('private, no-store');
      // The links of the site lead to the frontend base, the demo, and keep their language.
      expect(preview.html).toContain(`<a href="${demo}/" aria-current="true">English</a><a href="${demo}/de/">Deutsch</a>`);

      // Visitors still get the cached live page, before and after the preview.
      expect(await sectionHeader()).toBe('Section content');

      ddev('publish-workspace', workspace);
      expect(await sectionHeader()).toBe('Section draft');
      expect(drafts()).toBe('0');
    } finally {
      ddev('mysql', '-e', `UPDATE be_users SET workspace_id = ${Number(selected)} WHERE username = 'admin'`);
      ddev('mysql', '-e', `DELETE FROM tt_content WHERE t3ver_wsid = ${workspace} AND t3ver_oid = 225`);
      ddev('edit-record', 'tt_content', '225', 'header', 'Section content');
      setSiteSettings(cachedSettings);
    }
    expect(await sectionHeader()).toBe('Section content');
  }, 60_000);
});

describe('freshness of cached pages', () => {
  test('a change behind TYPO3s back stays unseen until an editor flushes the frontend caches', async () => {
    expect(await sectionHeader()).toBe('Section content');
    try {
      ddev('mysql', '-e', "UPDATE tt_content SET header = 'Unseen' WHERE uid = 225");
      expect(await sectionHeader()).toBe('Section content');

      // The backend's "Flush frontend caches".
      ddev('exec', 'vendor/bin/typo3', 'cache:flush', '--group', 'pages');
      expect(await sectionHeader()).toBe('Unseen');
    } finally {
      ddev('edit-record', 'tt_content', '225', 'header', 'Section content');
    }
  }, 30_000);

  test('saving a page refreshes it and the navigation of every page', async () => {
    expect([await navigationTitle(), (await render('/section')).html.includes('<h1>Section</h1>')]).toEqual(['Section', true]);
    try {
      ddev('edit-record', 'pages', '5', 'title', 'Renamed section');
      expect(await navigationTitle()).toBe('Renamed section');
      expect((await render('/section')).html).toContain('<h1>Renamed section</h1>');
    } finally {
      ddev('edit-record', 'pages', '5', 'title', 'Section');
    }
    expect(await navigationTitle()).toBe('Section');
  }, 30_000);

  test('hiding a page removes it from the navigation and its URL', async () => {
    const child = 'Section child';
    expect((await render('/about')).html).toContain(`<a href="/section/child">${child}</a>`);
    expect((await render('/section/child')).status).toBe(200);
    const uid = ddev('mysql', '-N', '-e', "SELECT uid FROM pages WHERE slug = '/section/child' AND sys_language_uid = 0");
    try {
      ddev('edit-record', 'pages', uid, 'hidden', '1');
      expect((await render('/section/child')).status).toBe(404);
      expect((await render('/about')).html).not.toContain(child);
    } finally {
      ddev('edit-record', 'pages', uid, 'hidden', '0');
    }
    expect((await render('/section/child')).status).toBe(200);
    expect((await render('/about')).html).toContain(`<a href="/section/child">${child}</a>`);
  }, 30_000);
});
