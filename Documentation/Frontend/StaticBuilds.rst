..  _frontend-static-builds:

=========================================
Build static pages from public data only
=========================================

..  code-block:: typescript

    function assertPublic(response: Response, url: string): void {
      const cacheControl = response.headers.get('cache-control') ?? '';
      const directives = cacheControl.split(',').map((directive) =>
        directive.split('=')[0].trim().toLowerCase(),
      );
      if (directives.includes('private') || directives.includes('no-store')) {
        throw new Error(`${url}: not public (Cache-Control: ${cacheControl})`);
      }
      if (response.headers.has('set-cookie')) {
        throw new Error(`${url}: not public (Set-Cookie)`);
      }
    }

    const url = 'https://cms.example.org/_api/headless_pages/1';
    const response = await fetch(url, { credentials: 'omit' });
    assertPublic(response, url);
    if (!response.ok) throw new Error(`${url}: ${response.status}`);
    const page = await response.json();

A static build publishes everything it fetches. Send no session cookies,
``Authorization`` header, API key or preview header. Login-protected pages
then answer ``404`` and cannot become public build output.

Apply the guard to every fetched API response and file, before writing it
to build caches or artifacts. Reject ``private`` and ``no-store`` directives
and any ``Set-Cookie`` header. A missing cache header is not permission to
send credentials: anonymous fetching and response checks are separate
requirements. Never reuse recordings or caches from a session or preview.

Discover public URLs through the JSON sitemap index and its pages; see
:doc:`../Endpoints/Sitemaps`. Fetch each language anonymously below its own
base. Generate types from the CLI document at build time as described in
:doc:`Contract`, not from a visitor's session.

Keep forms live in the browser
===============================

Render the form content element's descriptor into the static page. Start
its interaction only when the browser talks to TYPO3; never bake state,
request ids or a visitor's answers into HTML. See :doc:`../Forms/Protocol`.

Serve the API below ``/_api/`` on the frontend's origin for browser form and
session requests. The static HTML stays public; interaction responses are
never cached or added to the build. Use a request-time frontend instead
of a static build for member pages and editor previews.

..  _frontend-static-search:

Add search without a backend
============================

:doc:`headless_search </Search/Index>` needs TYPO3 at runtime. A static site
can search its own HTML instead: `Pagefind <https://pagefind.app>`__ indexes
the finished build and searches it in the browser.

..  list-table::
    :header-rows: 1
    :widths: 24 38 38

    *   -
        -   Pagefind
        -   headless_search
    *   -   Needs TYPO3 at runtime
        -   No
        -   Yes, and an index filled by TYPO3's own page rendering
    *   -   Login-protected pages
        -   No, anyone can download the whole index
        -   Yes, for the user group combinations TYPO3 indexed
    *   -   New content appears
        -   With the next build
        -   When TYPO3 indexes the page again
    *   -   Finds
        -   Words, beginnings of words and quoted phrases
        -   Parts of words, quoted phrases and the operators ``+``, ``|``, ``-``

Mark the content of every page that search engines may index, in its layout:

..  code-block:: html

    <html lang="de">
      <body>
        <main data-pagefind-body>…</main>
      </body>
    </html>

Once one page carries ``data-pagefind-body``, Pagefind skips every page
without it. Leave it out where the page's robots meta says ``noindex``. Each
``<html lang>`` gets its own index, so visitors find pages in their language.
Exclude repeated or technical parts with ``data-pagefind-ignore``.

Index the output directory after the build, here ``dist/``:

..  code-block:: json

    {
      "scripts": {
        "build": "astro build && pagefind --site dist"
      },
      "devDependencies": {
        "pagefind": "^1.6.0"
      }
    }

Load Pagefind when the visitor starts to search, not with the page:

..  code-block:: typescript

    type SearchResult = { url: string; excerpt: string; meta: { title?: string } };

    const bundle = '/pagefind/pagefind.js';

    export async function search(term: string): Promise<SearchResult[]> {
      const pagefind = await import(/* @vite-ignore */ bundle);
      const { results } = await pagefind.search(term);
      return Promise.all(
        results.slice(0, 10).map((result: { data(): Promise<SearchResult> }) => result.data()),
      );
    }

Below a sub-path, prefix ``bundle`` with it. ``excerpt`` is HTML with the
matches in ``<mark>``. If your site sends a content security policy, allow
``'wasm-unsafe-eval'`` in ``script-src``. The bundle exists only in the built
output, so test the search on a preview of ``dist/``, not on the dev server.

The index holds what the build rendered. Rebuild after content changes, and
index only builds that fetched public data as described above.

The `project website
<https://github.com/maikschneider/tca-api-headless/blob/main/website/README.md#search>`__
uses this setup for two sites in two languages, with filters per site and
a search dialog.
