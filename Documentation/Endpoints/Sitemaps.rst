..  _endpoints-sitemaps:

========================================
Serve sitemap.xml and feed static builds
========================================

..  code-block:: bash

    curl 'https://cms.example.org/_api/headless_sitemap'
    curl 'https://cms.example.org/_api/headless_sitemap?sitemap=pages&page=1'
    curl 'https://cms.example.org/_api/headless_sitemap?format=xml'

..  code-block:: json
    :caption: A JSON sitemap page (shortened)

    {
        "sitemap": "pages",
        "page": 1,
        "totalPages": 1,
        "urls": [
            {"loc": "https://www.example.org/about", "lastModified": null,
             "changefreq": "weekly", "priority": 0.5}
        ]
    }

Without ``sitemap``, the JSON index returns ``sitemaps`` entries with
``sitemap``, ``page`` and ``lastModified``. Read every listed page for a static
build. Add ``format=xml`` for an XML ``sitemapindex`` or ``urlset`` containing
the same URLs. Unknown dates are ``null``; XML omits them, empty change
frequencies and zero priorities.

Choose which pages appear
=========================

The ``pages`` sitemap uses EXT:seo's site settings
``seo.sitemap.pages.excludedDoktypes``, ``excludePagesRecursive`` and
``additionalWhere``. The SEO set's defaults apply without that set: no folders,
links, shortcuts, spacers, mount points, no-index pages or pages with their own
canonical URL. Only API-deliverable pages appear, ordered by uid. Translations
must satisfy ``additionalWhere`` too. Redirected URLs stay listed.

Each request is per site/language (for example ``/de/_api/…``). URLs use
:doc:`/Configuration/FrontendHost`. Configure URLs per page with
``tca_api_headless.sitemap.itemsPerPage`` (default 1000). Record sitemaps join
the index through :doc:`/Extending/Records`. No TypoScript sitemap rendering
or EXT:seo page-type request is used.

Serve the XML from your frontend
================================

..  code-block:: typescript
    :caption: Astro: src/pages/sitemap.xml.ts (one language)

    import type { APIRoute } from 'astro';

    export const prerender = false;
    const api = 'https://cms.example.org/_api/headless_sitemap';

    export const GET: APIRoute = async ({ url }) => {
      const query = new URLSearchParams({ format: 'xml' });
      for (const name of ['sitemap', 'page']) {
        const value = url.searchParams.get(name);
        if (value !== null) query.set(name, value);
      }
      const response = await fetch(`${api}?${query}`);
      return new Response(await response.text(), {
        status: response.status,
        headers: { 'Content-Type': response.headers.get('Content-Type') ?? 'application/xml' },
      });
    };

Repeat the route below each language base with the matching API prefix. The
XML index links to ``<language base>sitemap.xml?sitemap=pages&page=1`` on the
frontend. List each language's index in ``robots.txt``. Static frontends can
write these files during their build instead.

..  list-table::
    :header-rows: 1

    *   -   Status
        -   Meaning
        -   Your frontend
    *   -   ``400``
        -   Invalid format/page, or ``page`` without ``sitemap``.
        -   Use only ``format=xml`` and positive pages starting at 1.
    *   -   ``404``
        -   Unknown sitemap or page beyond the last.
        -   Follow the index; preserve the status.

JSON uses the optional response cache; XML bypasses it. If needed, cache public
XML at your frontend or CDN; see :doc:`/Configuration/Caching`.
