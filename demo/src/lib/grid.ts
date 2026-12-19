import { ApiError, createApiClient, hydraItems } from '@xima-media/tca-api-client';
import type { components, paths } from '../api/grid';
import { backendSessionCookie, fetchWithRetries, sessionCookie, type Visitor, typo3Origin } from './api';

// The fixture site "grid" (`/grid/`): the b13/container types of the
// headless_grid fixture, typed by the site's own OpenAPI document. Its pages
// are the demo's paths below /grid, in English, German (/grid/de) and French
// in free mode (/grid/fr).
export const gridBase = '/grid';
const grid = createApiClient<paths>({ baseUrl: typo3Origin + gridBase });

type Schemas = components['schemas'];
export type GridPage = Schemas['HeadlessPagesRead'];
export type GridContent = GridPage['regions'][string][number];

const languages = { '/de': 'de', '/fr': 'fr' } as const;

/** The language of a path below /grid and the page path in that language. */
export function gridRoute(pathname: string): { prefix: string; htmlLang: string; path: string } {
  for (const [prefix, htmlLang] of Object.entries(languages)) {
    if (pathname === prefix || pathname.startsWith(prefix + '/')) {
      return { prefix, htmlLang, path: pathname.slice(prefix.length) || '/' };
    }
  }

  return { prefix: '', htmlLang: 'en', path: pathname || '/' };
}

// The page at the path, null without one. Only a visitor with a TYPO3 session
// sends its cookie. A visitor with a backend session gets the preview, like
// on the main site, or the live page if TYPO3 doesn't let that user preview
// (403).
export async function loadGridPage(prefix: string, path: string, visitor: Visitor): Promise<GridPage | null> {
  const session = visitor.session === undefined ? [] : [`${sessionCookie}=${visitor.session}`];
  if (visitor.backendSession !== undefined) {
    try {
      return await load(prefix, path, { Cookie: [...session, `${backendSessionCookie}=${visitor.backendSession}`].join('; '), 'X-TCA-API-Preview': '1' });
    } catch (error) {
      if (!(error instanceof ApiError && error.status === 403)) {
        throw error;
      }
    }
  }

  return load(prefix, path, session.length === 0 ? {} : { Cookie: session[0] });
}

async function load(prefix: string, path: string, headers: Record<string, string>): Promise<GridPage | null> {
  const options = { baseUrl: typo3Origin + gridBase + prefix, headers, fetch: fetchWithRetries };
  const found = hydraItems((await grid.GET('/_api/headless_pages', { ...options, params: { query: { path } } })).data)[0];
  if (found === undefined) {
    return null;
  }
  try {
    return (await grid.GET('/_api/headless_pages/{uid}', { ...options, params: { path: { uid: found.uid } } })).data ?? null;
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) {
      return null;
    }
    throw error;
  }
}
