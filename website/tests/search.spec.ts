import { test, expect, type Page } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { readFile } from 'node:fs/promises';
import { resolve } from 'node:path';

// Search runs on the build-time Pagefind index: one per language, filtered by
// site, loaded only when the dialog opens. Noindex pages are never indexed.
type Route = { output: string; site: string; uid: number; language: string };
const root = resolve(process.env.WEBSITE_DIST ?? 'dist');
const manifest = JSON.parse(await readFile(root + '/routes.json', 'utf8')) as { base: string; routes: Route[] };
const prefix = manifest.base.replace(/\/$/, '');
const home = (site: string, language: string) => manifest.routes.find((route) => route.site === site && route.language === language && route.uid === (site === 'website' ? 2000 : 3000))!.output;
const local = (output: string) => `${root}${output.slice(prefix.length)}index.html`;
const indexable = async (route: Route) => !(await readFile(local(route.output), 'utf8')).match(/<meta name="robots" content="([^"]*)"/)![1].includes('noindex');
const isSearchCode = (url: string) => /\/pagefind\/|\/search\.js$/.test(new URL(url).pathname);
// Kettenblatt is named on product pages too, so it proves the site filter.
const terms = { website: { en: ['translations', 'Kettenblatt'], de: ['Übersetzungen', 'Kettenblatt'] }, kettenblatt: { en: ['repair', 'Kettenblatt'], de: ['Reparatur', 'Kettenblatt'] } } as const;

const resultLinks = (page: Page) => page.locator('dialog.search .search-results a');
const searchFor = async (page: Page, term: string) => {
  await page.getByRole('searchbox').fill('');
  await expect(resultLinks(page)).toHaveCount(0);
  await page.getByRole('searchbox').fill(term);
  await expect(resultLinks(page).first()).toBeVisible();
};

test.describe('with JS', () => {
  test.use({ javaScriptEnabled: true });

  test('the page loads no search code until the dialog opens', async ({ page }) => {
    const requests: string[] = [];
    page.on('request', (request) => requests.push(request.url()));
    await page.goto(home('website', 'en'), { waitUntil: 'networkidle' });
    expect(requests.filter(isSearchCode)).toEqual([]);
    await page.getByRole('button', { name: 'Search' }).click();
    await searchFor(page, 'regions');
    expect(requests.filter(isSearchCode).map((url) => new URL(url).pathname)).toEqual(expect.arrayContaining([`${prefix}/search.js`, `${prefix}/pagefind/pagefind.js`]));
  });

  for (const site of ['website', 'kettenblatt'] as const) {
    for (const language of ['en', 'de'] as const) {
      test(`${site} ${language}: results link pages of this site and language`, async ({ page }) => {
        const routes = manifest.routes.filter((route) => route.site === site && route.language === language).map((route) => route.output);
        await page.goto(home(site, language));
        await page.locator('.search-open').click();
        for (const term of terms[site][language]) {
          await searchFor(page, term);
          const hrefs = await resultLinks(page).evaluateAll((links) => links.map((link) => link.getAttribute('href')));
          expect(hrefs.filter((href) => !routes.includes(href!)), term).toEqual([]);
        }
        const href = await resultLinks(page).first().getAttribute('href');
        await resultLinks(page).first().click();
        await expect(page).toHaveURL(new URL(href!, page.url()).href);
      });

      test(`${site} ${language}: the index holds exactly the indexable pages`, async ({ page }) => {
        const routes = manifest.routes.filter((route) => route.site === site && route.language === language);
        const expected = [];
        for (const route of routes) if (await indexable(route)) expected.push(route.output);
        await page.goto(home(site, language));
        const indexed = await page.evaluate(async ({ prefix, site }) => {
          const pagefind = await import(`${prefix}/pagefind/pagefind.js`);
          await pagefind.options({ baseUrl: `${prefix}/` });
          const search = await pagefind.search(null, { filters: { site } });
          return Promise.all(search.results.map(async (result: { data(): Promise<{ url: string }> }) => (await result.data()).url));
        }, { prefix, site });
        expect(indexed.sort()).toEqual(expected.sort());
      });
    }
  }

  test('the 404 page is not indexed', async ({ page }) => {
    await page.goto(home('website', 'en'));
    const urls = await page.evaluate(async (prefix) => {
      const pagefind = await import(`${prefix}/pagefind/pagefind.js`);
      await pagefind.options({ baseUrl: `${prefix}/` });
      const search = await pagefind.search('page not found');
      return Promise.all(search.results.map(async (result: { data(): Promise<{ url: string }> }) => (await result.data()).url));
    }, prefix);
    expect(urls).not.toContain(`${prefix}/404.html`);
  });

  test('Enter before the module loaded keeps the dialog, and a failed index load says so', async ({ page }) => {
    let release = () => {};
    await page.route('**/search.js', async (route) => {
      await new Promise<void>((resolve) => { release = resolve; });
      await route.continue();
    });
    await page.route('**/pagefind/*.pf_meta', (route) => route.abort());
    const url = home('website', 'en');
    await page.goto(url);
    await page.locator('.search-open').click();
    await page.getByRole('searchbox').fill('regions');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('dialog')).toBeVisible();
    expect(page.url()).toBe(new URL(url, page.url()).href);
    release();
    await expect(page.getByRole('status')).toHaveText('Search could not be loaded.');
  });

  test('keyboard: button, / and Ctrl+K open, Escape closes and returns focus', async ({ page }) => {
    await page.goto(home('website', 'de'));
    const dialog = page.getByRole('dialog');
    const opener = page.getByRole('button', { name: 'Suche', exact: true });
    await opener.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('searchbox')).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(opener).toBeFocused();

    await page.keyboard.press('/');
    await expect(page.getByRole('searchbox')).toBeFocused();
    await page.keyboard.type('a/b');
    await expect(page.getByRole('searchbox')).toHaveValue('a/b');
    // The native search field clears on the first Escape, the second closes.
    await page.keyboard.press('Escape');
    await expect(page.getByRole('searchbox')).toHaveValue('');
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();

    await page.keyboard.press('Control+k');
    await expect(page.getByRole('searchbox')).toBeFocused();
    await page.getByRole('button', { name: 'Suche schließen' }).click();
    await expect(dialog).toBeHidden();
  });

  for (const scheme of ['light', 'dark'] as const) {
    for (const [site, language] of [['website', 'en'], ['kettenblatt', 'de']] as const) {
      test(`axe ${scheme}: open search with results on ${site} ${language}`, async ({ page }) => {
        await page.emulateMedia({ colorScheme: scheme, reducedMotion: 'reduce' });
        await page.goto(home(site, language));
        await page.locator('.search-open').click();
        await searchFor(page, terms[site][language][0]);
        const result = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice']).analyze();
        expect(result.violations.map((violation) => `${violation.id}: ${violation.nodes.map((node) => node.target.join(' ')).slice(0, 3).join(', ')}`)).toEqual([]);
      });
    }
  }
});

test('without JS the search control is not shown', async ({ page }) => {
  await page.goto(home('website', 'en'));
  await expect(page.locator('.search-open')).toBeHidden();
});
