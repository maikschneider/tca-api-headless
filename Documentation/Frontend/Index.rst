..  _frontend:

==========================
Wire a frontend to the API
==========================

Choose how you render your pages:

..  list-table::
    :header-rows: 1
    :widths: 25 75

    *   -   Mode
        -   Use it for
    *   -   Static build
        -   Public pages fetched anonymously. See :doc:`StaticBuilds`.
    *   -   Server-rendered
        -   Per-request pages with the visitor's session forwarded to TYPO3.
            See :doc:`Sessions`.
    *   -   Browser
        -   Pages through ``/_api/`` on the frontend's origin, with session
            cookies sent by the browser. Cross-origin reads are public only.

Forms start their interaction in the browser in every mode, including on
static or cached pages. See :doc:`../Forms/Protocol`.

Resolve the requested path
==========================

..  code-block:: typescript

    import { ApiError, createApiClient, hydraItems } from '@xima-media/tca-api-client';
    import type { paths } from './api/schema';

    const cms = 'https://cms.example.org';
    const api = createApiClient<paths>({ baseUrl: cms });

    function frontendUrl(url: string): string {
      const target = new URL(url);
      return target.origin === cms && !/^\/(\/|fileadmin\/|typo3temp\/)/.test(target.pathname)
        ? target.pathname + target.search + target.hash
        : url;
    }

    async function resolve(path: string, options: {
      baseUrl: string;
      headers: Record<string, string>;
    }) {
      const { data: lookup } = await api.GET('/_api/headless_pages', {
        ...options, params: { query: { path } },
      });
      if (!lookup) throw new Error('Missing path lookup');
      if (lookup.redirect) {
        return { status: lookup.redirect.statusCode, redirect: frontendUrl(lookup.redirect.url) };
      }
      const uid = hydraItems(lookup)[0]?.uid;
      if (uid === undefined) return { status: 404, page: lookup.errorPage };
      try {
        const { data: page } = await api.GET('/_api/headless_pages/{uid}', {
          ...options, params: { path: { uid } },
        });
        if (!page) throw new Error('Missing page');
        if (page.target === null) return { status: 404 };
        if (page.target !== undefined) {
          return {
            status: 307,
            redirect: page.target.uid === null ? page.target.url : frontendUrl(page.target.url),
          };
        }
        return { status: 200, page };
      } catch (error) {
        if (error instanceof ApiError && error.status === 404) return { status: 404, page: lookup.errorPage };
        throw error;
      }
    }

Split your incoming URL into the site language base and the path below it.
For ``/de/ueber-uns``, pass ``path: '/ueber-uns'`` and
``baseUrl: 'https://cms.example.org/de'``. Generate ``paths`` from your site's
document as described in :doc:`Contract`; supply session headers per request
as described in :doc:`Sessions`.

The path lookup returns at most one member. Handle its ``redirect`` before
reading that member. ``redirect`` exists only with EXT:redirects installed;
without it, your generated types lack the property, so drop that branch.
An empty collection means not found; render its
``errorPage`` if present, with HTTP ``404``. Then fetch the page by uid.
A shortcut or link page has ``target``: redirect to its URL with ``307``;
``target: null`` means not found. A normal page has no ``target``.

Page and redirect URLs are absolute. Prefer configuring
``tca_api_headless.frontendBase`` to rewriting them yourself; see
:doc:`../Configuration/FrontendHost`. Without it, the helper above converts
same-origin TYPO3 page URLs into frontend paths. Keep files, other origins
and paths starting with ``//`` absolute. A target with ``uid: null`` is
outside the site and must stay unchanged, even on the TYPO3 host.

Load ``headless_bootstrap`` below the same language base for shared site data
and navigation; see :doc:`../Endpoints/Navigation`. Render page ``regions``
and set SEO data from ``meta``. On a plugin detail URL, the lookup's ``title``
is route-specific; the page-by-uid request does not know the record route.
See :doc:`../Extending/Records` for plugin arguments and title providers.

Handle errors deliberately
==========================

The client throws ``ApiError`` for non-success responses. Catch failures
before your server starts streaming HTML so you can set the correct status.

..  list-table::
    :header-rows: 1

    *   -   Answer
        -   Client action
    *   -   ``400``
        -   Fix the request, such as a missing ``path``. Do not retry.
    *   -   ``403`` during preview
        -   Retry the live read without the preview header.
    *   -   ``404``
        -   Render not found, using ``errorPage`` when supplied. This also
            covers a page removed between lookup and fetch.
    *   -   ``502``, ``503``, ``504`` or no response
        -   Retry GET requests a bounded number of times. See :doc:`Sessions`.
    *   -   Other failure, or exhausted read retries
        -   Answer ``503`` with ``Retry-After`` and ``Cache-Control: no-store``.

..  toctree::
    :maxdepth: 1

    Contract
    Sessions
    StaticBuilds
