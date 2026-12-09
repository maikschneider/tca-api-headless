import { createApiClient } from '@xima-media/tca-api-client';
import type { HeadlessPagesRead, paths } from '../api/catalog';
import { typo3Origin } from './api';

// The fixture site "catalog": its own content types, typed by its own OpenAPI document.
const catalog = createApiClient<paths>({ baseUrl: `${typo3Origin}/catalog` });

export type CatalogContent = HeadlessPagesRead['regions'][string][number];

export async function loadCatalogPage(uid: number): Promise<HeadlessPagesRead> {
  const { data } = await catalog.GET('/_api/headless_pages/{uid}', { params: { path: { uid } } });
  if (data === undefined) {
    throw new Error(`No catalog page ${uid}`);
  }

  return data;
}

/** One line per content element, narrowed by CType to the columns of its type. */
export function summary(content: CatalogContent): string {
  switch (content.CType) {
    case 'catalog_teaser':
      return `${content.header} [${(content.tx_contentcatalog_tags ?? []).join(', ')}] (${(content.tx_contentcatalog_categories ?? []).map((category) => category.title).join(', ')})`;
    case 'catalog_accordion':
      return `${content.header}: ${(content.tx_contentcatalog_items ?? []).map((item) => item.title).join(' / ')}`;
    case 'shortcut':
      return `${content.header} -> ${content.records.map(summary).join('; ')}`;
    default:
      return `${content.CType}: ${content.header}`;
  }
}
