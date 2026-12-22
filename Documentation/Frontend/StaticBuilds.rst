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
session requests. The static HTML stays public; interaction responses stay
private and are never added to the build. Use a request-time frontend instead
of a static build for member pages and editor previews.
