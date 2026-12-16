..  _clients:

==================
Client integration
==================

A recipe for a frontend that renders TYPO3 pages from the API: routing,
redirects, errors, sessions, caching, retries and static builds. It needs no
framework; the repository's demo (Astro, rendered on the server) implements
every step in
`demo/src/lib/api.ts <https://github.com/maikschneider/tca-api-headless/blob/main/demo/src/lib/api.ts>`__
and
`demo/src/pages/[...path].astro <https://github.com/maikschneider/tca-api-headless/blob/main/demo/src/pages/%5B...path%5D.astro>`__,
and CI runs it against the test site on TYPO3 13.4 and 14.3.

Rendering modes
===============

..  list-table::
    :header-rows: 1
    :widths: 25 75

    *   -   Mode
        -   What it may render
    *   -   Static build
        -   Public pages only, fetched anonymously, see `Static builds`_.
    *   -   Server-rendered
        -   Every page, per request, with the visitor's session forwarded to
            TYPO3, see `Sessions and preview`_.
    *   -   Browser
        -   Every page through ``/_api/`` on the frontend's origin, where the
            browser sends the session cookie itself; another origin reads
            public pages only, see :ref:`deployment`.

Forms always run in the browser, also on a cached or static page: the page
carries the form element, the browser begins the interaction with TYPO3, see
:ref:`forms`.

Routing
=======

The frontend splits its URL into the site language (its base, e.g. ``/de``)
and the path below it, and asks the API below that language base:

#.  ``GET /de/_api/headless_pages?path=/ueber-uns`` looks up the path, see
    :ref:`resources-lookup`.
#.  The answer carries ``redirect``: redirect with its ``statusCode`` to its
    ``url``, see :ref:`resources-redirects`.
#.  The collection is empty: answer ``404``, with the site's ``errorPage``
    if it carries one, see :ref:`resources-error-pages`.
#.  ``GET /de/_api/headless_pages/{uid}`` with the ``uid`` it found. A page
    with ``target`` (link page, shortcut) is a redirect to ``target.url``
    (``307``, like the frontend), ``target: null`` a ``404``, see
    :ref:`resources-shortcut-pages`. A ``404`` (the page went away since the
    lookup) is a ``404`` too.
#.  Render the page. Data that is the same on every page, like the
    navigation and the languages, comes from ``GET /de/_api/headless_bootstrap``
    (cached once per language), see :ref:`resources-bootstrap`.

URLs in the answers are absolute TYPO3 URLs, or frontend URLs with
:confval:`tca-api-headless-frontendbase`. Without a frontend base, the frontend
turns page URLs of its TYPO3 origin into its own paths and leaves files
(``/fileadmin/``, ``/typo3temp/``), other hosts and paths starting with ``//``
(a browser reads them as another host) as they are.

..  code-block:: typescript

    import { createApiClient, hydraItems } from '@xima-media/tca-api-client';
    import type { paths } from './api/schema';

    const cms = 'https://cms.example.org';
    const api = createApiClient<paths>({ baseUrl: cms });

    // Page URLs of the TYPO3 origin become paths of the frontend; files, other
    // hosts and paths starting with `//` (another host for a browser) stay.
    function frontendUrl(url: string): string {
      const target = new URL(url);
      return target.origin === cms && !/^\/(\/|fileadmin\/|typo3temp\/)/.test(target.pathname) ? target.pathname + target.search + target.hash : url;
    }

    // `options` holds the language base and the visitor's cookie, see below.
    async function resolve(path: string, options: { baseUrl: string; headers: Record<string, string> }) {
      const { data: lookup } = await api.GET('/_api/headless_pages', { ...options, params: { query: { path } } });
      if (lookup?.redirect) return { redirect: frontendUrl(lookup.redirect.url), status: lookup.redirect.statusCode };
      const uid = hydraItems(lookup)[0]?.uid;
      if (uid === undefined) return { status: 404, page: lookup?.errorPage };
      const { data: page } = await api.GET('/_api/headless_pages/{uid}', { ...options, params: { path: { uid } } });
      const target = page!.target;
      if (target === null) return { status: 404 };
      // A target outside the site (uid null) stays where it is, also on the TYPO3 host.
      if (target !== undefined) return { redirect: target.uid === null ? target.url : frontendUrl(target.url), status: 307 };
      return { status: 200, page };
    }

The client throws ``ApiError`` for every answer that is not ok; catch a
``404`` of the second request as not found.

Errors
======

..  list-table::
    :header-rows: 1
    :widths: 30 70

    *   -   Answer
        -   Frontend
    *   -   ``400``
        -   A request the client built wrong (e.g. no ``path``). Not retried;
            fix the client.
    *   -   ``403`` to a preview
        -   The backend user may not preview: request the live page without
            the preview header.
    *   -   ``404``
        -   Not found, with ``errorPage`` when the site configures one.
    *   -   ``502``, ``503``, ``504``, no answer
        -   TYPO3 or its proxy is briefly unavailable: retry the read, see
            `Retries`_.
    *   -   Any other failure
        -   Answer ``503`` with ``Retry-After`` and
            ``Cache-Control: no-store``: no cache keeps the failure, and
            crawlers come back instead of dropping the page.

Sessions and preview
====================

What the API answers depends on the frontend user and, for a preview, on the
editor. A server-rendered frontend forwards the visitor's cookies per request:

*   ``fe_typo_user`` only when the visitor has it, and only to the TYPO3
    origin. One client serves all visitors; the cookie is an option of each
    request, never of the client.
*   ``be_typo_user`` and ``X-TCA-API-Preview: 1`` only for a preview, e.g.
    when the visitor has a backend session, with the live request as fallback
    on ``403``, see :ref:`preview`.
*   Login, logout and password recovery are TYPO3's: a form posts to
    ``/_api/headless_session`` on the frontend's origin, see :ref:`login`.

..  code-block:: typescript

    function requestOptions(language: string, visitor: { session?: string; backendSession?: string }, preview: boolean) {
      const cookies = [
        visitor.session && `fe_typo_user=${visitor.session}`,
        preview && `be_typo_user=${visitor.backendSession}`,
      ].filter(Boolean);
      return {
        baseUrl: `https://cms.example.org${language === 'de' ? '/de' : ''}`,
        headers: { ...(cookies.length ? { Cookie: cookies.join('; ') } : {}), ...(preview ? { 'X-TCA-API-Preview': '1' } : {}) },
        fetch: fetchWithRetries,
      };
    }

Caching
=======

Every API answer to a logged-in frontend user and every preview carries
``Cache-Control: private, no-store``, see :ref:`deployment`. The frontend
keeps that promise for its own responses:

*   A page rendered with a session or a preview: ``private, no-store``.
*   A page without: public for a short time (the demo: ``public, max-age=60``),
    with ``Vary: Cookie``.
*   A failure: ``no-store``.

An in-memory cache of the frontend, if any, keys answers by their session or
stores anonymous answers only.

Retries
=======

Reads change nothing, so a read that gets no answer or ``502``, ``503`` or
``504`` is sent again, a bounded number of times with a short pause. Other
answers are final. The demo tries a read three times in all:

..  code-block:: typescript

    async function fetchWithRetries(request: Request): Promise<Response> {
      for (let attempt = 1; ; attempt++) {
        const last = attempt === 3 || request.method !== 'GET';
        try {
          const response = await fetch(request.clone());
          if (last || ![502, 503, 504].includes(response.status)) return response;
          await response.body?.cancel();
        } catch (error) {
          if (last) throw error;
        }
        await new Promise((resolve) => setTimeout(resolve, 100 * attempt));
      }
    }

Writes are never retried blindly:

*   A form submission is retried with the same ``requestId`` and body: TYPO3
    answers the stored result and runs nothing twice. A lost answer is
    recovered by resuming the interaction, never by sending the values again
    under a new ``requestId``, see :ref:`forms` ("Retries").
*   Login and password recovery are not retried automatically: they are rate
    limited per IP address; show the error instead.

Static builds
=============

A static build publishes everything it fetches, so it fetches only what every
visitor may see:

*   No session cookie, no ``Authorization`` header or API key, no preview
    header. Login-protected pages then answer ``404`` and never become part of
    the build.
*   Refuse any answer that TYPO3 marks as private (``Cache-Control`` with
    ``private`` or ``no-store``) or that opens a session (``Set-Cookie``), so
    a misconfigured build fails instead of publishing a visitor's data. The
    repository's website build does this for every API answer and file in
    `website/src/lib/recorder.ts <https://github.com/maikschneider/tca-api-headless/blob/main/website/src/lib/recorder.ts>`__.
*   Never write answers of a session into the build's caches or artifacts.
    Forms on static pages begin their interaction in the browser, so no
    interaction state is in the HTML.
*   Generate client types at build time from the CLI
    (``vendor/bin/typo3 tca-api:openapi <site>``), see :ref:`contract`.

..  code-block:: typescript

    function assertPublic(response: Response, url: string): void {
      const cacheControl = response.headers.get('cache-control') ?? '';
      const directives = cacheControl.split(',').map((directive) => directive.split('=')[0].trim().toLowerCase());
      if (directives.includes('private') || directives.includes('no-store')) throw new Error(`${url}: not public (Cache-Control: ${cacheControl})`);
      if (response.headers.has('set-cookie')) throw new Error(`${url}: not public (Set-Cookie)`);
    }

Checks
======

*   ``demo/tests/demo.test.ts`` renders the built demo: path lookup, page,
    redirects of EXT:redirects and link pages, ``404`` with the error page,
    login-protected pages with and without a session, previews with fallback,
    the cache headers, and reads behind a proxy that answers ``503``: retried
    until TYPO3 answers, ``503`` with ``no-store`` after the third attempt.
*   ``demo/tests/recovery.browser.ts`` recovers lost form submissions and
    answers in Chromium, see :ref:`forms`.
*   ``website/tests/unit/static.test.ts`` proves that the website build sends
    no credentials and refuses private answers and sessions; the website build
    in CI records every answer through that check.
