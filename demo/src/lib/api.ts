import { ApiError, createApiClient, hydraItems } from '@xima-media/tca-api-client';
import type { HeadlessBootstrapRead, HeadlessPagesRead, HeadlessPagesRedirect, paths } from '../api/schema';

// The TYPO3 site that serves the API. Only this origin ever gets the visitor's cookie.
export const typo3Origin = new URL(process.env.TYPO3_BASE_URL ?? 'http://tca-api-headless.ddev.site').origin;
// The same site as the browser reaches it; it may differ from the server's view (e.g. inside a container network).
export const typo3PublicOrigin = new URL(process.env.TYPO3_PUBLIC_URL ?? typo3Origin).origin;
export const sessionCookie = process.env.TYPO3_SESSION_COOKIE ?? 'fe_typo_user';
// An editor's backend session: with it, pages are previewed (hidden, scheduled and workspace content).
export const backendSessionCookie = process.env.TYPO3_BACKEND_SESSION_COOKIE ?? 'be_typo_user';

/** The TYPO3 sessions of a visitor, as their cookies arrive at the demo. */
export interface Visitor {
  session?: string;
  backendSession?: string;
}

// Every language mode of the site: connected (de), free without (fr) and with
// a fallback to the default language (es), and fallback (it).
export const languages = {
  en: { prefix: '', htmlLang: 'en' },
  de: { prefix: '/de', htmlLang: 'de' },
  fr: { prefix: '/fr', htmlLang: 'fr' },
  es: { prefix: '/es', htmlLang: 'es' },
  it: { prefix: '/it', htmlLang: 'it' },
} as const;
export type Language = keyof typeof languages;

// One client for all requests; language and visitor are options of each call.
const api = createApiClient<paths>({ baseUrl: typo3Origin });

// Gateway answers of a proxy in front of TYPO3 that is briefly unavailable.
const transient = [502, 503, 504];

// Fetches like `fetch`, but a read that loses its connection or gets a gateway
// error is tried again, three times in all. Reads change nothing, so this is
// safe; anything else goes out once (form submissions retry with their own
// `requestId`).
export async function fetchWithRetries(request: Request): Promise<Response> {
  for (let attempt = 1; ; attempt++) {
    const last = attempt === 3 || request.method !== 'GET';
    try {
      const response = await fetch(request.clone());
      if (last || !transient.includes(response.status)) {
        return response;
      }
      await response.body?.cancel();
    } catch (error) {
      if (last) {
        throw error;
      }
    }
    await new Promise((resolve) => setTimeout(resolve, 100 * attempt));
  }
}

/** Splits a demo URL path into its language and the page path of that language. */
export function route(pathname: string): { language: Language; path: string } {
  for (const [language, { prefix }] of Object.entries(languages)) {
    if (prefix !== '' && (pathname === prefix || pathname.startsWith(prefix + '/'))) {
      return { language: language as Language, path: pathname.slice(prefix.length) || '/' };
    }
  }

  return { language: 'en', path: pathname || '/' };
}

// Files stay with TYPO3: its default storage and processed images.
const typo3FilePaths = ['/fileadmin/', '/typo3temp/'];

/** A page URL of the TYPO3 site as a path of the demo; other URLs stay as they are. */
export function demoHref(url: string): string {
  const target = new URL(url);
  // A path starting with `//` would leave the demo for another host.
  if (target.origin !== typo3Origin || target.pathname.startsWith('//') || typo3FilePaths.some((path) => target.pathname.startsWith(path))) {
    return url;
  }

  return target.pathname + target.search + target.hash;
}

/** JSON for a script element: `<` is escaped, so no value can close the element. */
export function jsonLd(value: unknown): string {
  return JSON.stringify(value).replace(/</g, '\\u003c');
}

/** Files are served by TYPO3, whose public URLs may be root-relative. */
export function fileUrl(publicUrl: string): string {
  return new URL(publicUrl, typo3Origin).href;
}

// The options of one API request: the language's base URL and, only if the
// visitor has a TYPO3 session, its cookie. A preview adds the backend session
// and the preview header. Nothing is shared between visitors.
function requestOptions(language: Language, visitor: Visitor, preview: boolean) {
  const cookies = [
    visitor.session === undefined ? null : `${sessionCookie}=${visitor.session}`,
    preview ? `${backendSessionCookie}=${visitor.backendSession}` : null,
  ].filter((cookie) => cookie !== null);

  return {
    baseUrl: typo3Origin + languages[language].prefix,
    headers: { ...(cookies.length > 0 ? { Cookie: cookies.join('; ') } : {}), ...(preview ? { 'X-TCA-API-Preview': '1' } : {}) },
    fetch: fetchWithRetries,
  };
}

export interface LoadedPage {
  page: HeadlessPagesRead;
  // The site data the demo shows on every page: its languages and its navigation "main".
  bootstrap: HeadlessBootstrapRead;
  // 404 for the site's error page, shown for a path without a page.
  status: 200 | 404;
}

/** Where the demo redirects to: its own path for a page of the site, another URL as it is. */
export interface Redirect {
  url: string;
  status: number;
}

// The page at the path with the site data of the language, as the visitor may
// see them, or where the visitor is sent instead: the redirect of
// EXT:redirects for the path, or the target of a link page or shortcut like
// the frontend's redirect (307). Null if there is neither. Path lookup first, then
// the composed page; the site data is loaded alongside. A path
// without a page shows the site's error page with 404, if TYPO3 sends one.
// A visitor with a backend session gets the preview, or the live page if
// TYPO3 doesn't let that user preview (403).
export async function loadPage(language: Language, path: string, visitor: Visitor): Promise<LoadedPage | Redirect | null> {
  if (visitor.backendSession !== undefined) {
    try {
      return await load(language, path, requestOptions(language, visitor, true));
    } catch (error) {
      if (!(error instanceof ApiError && error.status === 403)) {
        throw error;
      }
    }
  }

  return load(language, path, requestOptions(language, visitor, false));
}

async function load(language: Language, path: string, options: ReturnType<typeof requestOptions>): Promise<LoadedPage | Redirect | null> {
  const found = await lookUp(path, options);
  if (found.redirect !== undefined) {
    return { url: demoHref(found.redirect.url), status: found.redirect.statusCode };
  }
  try {
    if (found.uid === null) {
      return found.errorPage === undefined ? null : await withBootstrap(found.errorPage, 404, language, options);
    }
    const shown = await api.GET('/_api/headless_pages/{uid}', { ...options, params: { path: { uid: found.uid } } });
    if (shown.data === undefined) {
      throw new Error(`No page data for ${language}:${path}`);
    }
    if (shown.data.target !== undefined) {
      const { target } = shown.data;
      return target === null ? null : { url: target.uid === null ? target.url : demoHref(target.url), status: 307 };
    }

    return await withBootstrap(shown.data, 200, language, options);
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) {
      return null;
    }
    throw error;
  }
}

// The site data of the language. It is the same on every page, so TYPO3 caches it once.
async function withBootstrap(page: HeadlessPagesRead, status: LoadedPage['status'], language: Language, options: ReturnType<typeof requestOptions>): Promise<LoadedPage> {
  const bootstrap = await api.GET('/_api/headless_bootstrap', options);
  if (bootstrap.data === undefined) {
    throw new Error(`No site data for ${language}`);
  }

  return { page, bootstrap: bootstrap.data, status };
}

async function lookUp(path: string, options: ReturnType<typeof requestOptions>): Promise<{ uid: number | null; redirect?: HeadlessPagesRedirect; errorPage?: HeadlessPagesRead }> {
  const { data } = await api.GET('/_api/headless_pages', { ...options, params: { query: { path } } });

  return { uid: hydraItems(data)[0]?.uid ?? null, redirect: data?.redirect, errorPage: data?.errorPage };
}

const xmlEntities: Record<string, string> = { '&amp;': '&', '&lt;': '<', '&gt;': '>', '&quot;': '"', '&apos;': "'" };

// A sitemap XML document of the site at the API base URL: the index, or with the
// parameters "sitemap" and "page" of the search one page of a sitemap. The site
// has no frontend base, so its page URLs become URLs of the demo at the origin,
// like every link; the index then links to the demo's own sitemap.xml.
export async function sitemapXml(apiBase: string, search: URLSearchParams, origin: string): Promise<{ status: number; xml: string }> {
  const query = new URLSearchParams({ format: 'xml' });
  for (const name of ['sitemap', 'page']) {
    const value = search.get(name);
    if (value !== null) {
      query.set(name, value);
    }
  }
  const response = await fetchWithRetries(new Request(`${apiBase}/_api/headless_sitemap?${query}`));
  if (!response.ok) {
    return { status: response.status, xml: '' };
  }
  const xml = (await response.text()).replace(/<loc>([^<]*)<\/loc>/g, (_, loc: string) => {
    const url = new URL(demoHref(loc.replace(/&(amp|lt|gt|quot|apos);/g, (entity) => xmlEntities[entity] ?? entity)), origin).href;
    return `<loc>${url.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')}</loc>`;
  });

  return { status: 200, xml };
}
