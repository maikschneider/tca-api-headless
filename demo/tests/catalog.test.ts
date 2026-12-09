// The generated client of the site "catalog" against the TYPO3 site of
// `ddev init-typo3` (TYPO3_BASE_URL, default http://tca-api-headless.ddev.site).
import { describe, expect, test } from 'bun:test';
import { type CatalogContent, loadCatalogPage, summary } from '../src/lib/catalog';

describe('site-specific content catalog', () => {
  test('narrows the project content types of the site by CType', async () => {
    const page = await loadCatalogPage(1800);

    expect(page.regions.main?.map(summary)).toEqual([
      'text: Intro',
      'Teaser [news, events] (News, Events)',
      'Questions: First question / Second question',
      'table: Prices',
      'Shared -> Teaser [news, events] (News, Events); table: Prices',
    ]);
  });

  test('knows only the content types the site delivers', () => {
    // @ts-expect-error bullets is neither a content type nor a fallback type of the site
    const bullets: CatalogContent['CType'] = 'bullets';

    expect<string>(bullets).toBe('bullets');
  });
});
