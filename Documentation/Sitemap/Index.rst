..  _sitemap:

=======
Sitemap
=======

The API delivers the sitemaps of a site with frontend URLs: as sitemap XML
(`sitemaps.org <https://www.sitemaps.org/protocol.html>`__) for crawlers and
as JSON for static builds. Both come from the same reader and list the same
URLs. No TypoScript is read: EXT:seo's XML sitemap (page type 1533906435) is
not used.

Sitemaps
========

``pages``
    The pages EXT:seo's pages sitemap selects, with its site settings
    ``seo.sitemap.pages.excludedDoktypes``, ``excludePagesRecursive`` and
    ``additionalWhere`` (the defaults of its ``typo3/seo-sitemap`` set apply
    to sites without it: no folders, link pages, shortcuts, spacers or mount
    points, and no page with ``no_index`` or an own canonical URL). In another
    language, the page's translation must meet ``additionalWhere`` too, so a
    translation with ``no_index`` or its own canonical URL is left out there.
    Of these, only pages the API delivers are listed: of the doktypes
    ``headless_pages`` serves, visible and granted to the visitor through
    their rootline, and served in the request language (translations,
    :guilabel:`Hide default language of page` and fallbacks, like the
    frontend). A page lists its last change (``SYS_LASTCHANGED``, else
    ``tstamp``), change frequency and priority, ordered by uid. Like in
    EXT:seo, a page whose URL EXT:redirects redirects stays listed: matching
    every URL against the redirects would count hits.

Record sitemaps
    The records of a resource, registered by an extension, see
    :ref:`sitemap-records`.

Every sitemap is per site and language: the request language is the one of
the API prefix (``/de/_api/…``). The URLs are absolute and on the
:confval:`frontend base <tca-api-headless-frontendbase>`, see
:ref:`configuration-urls`. A sitemap has pages of
:confval:`tca_api_headless.sitemap.itemsPerPage <tca-api-headless-sitemap-itemsperpage>`
URLs (1000).

Requests
========

``GET /_api/headless_sitemap``
    The index: every page of every sitemap with URLs, with the last change of
    any URL of its sitemap.

``GET /_api/headless_sitemap?sitemap=<name>&page=<n>``
    A page of a sitemap (``page`` from 1, default 1). An unknown sitemap or a
    page after the last answers ``404``.

``format=xml``
    Answers either as sitemap XML (``application/xml``): a ``sitemapindex``
    or a ``urlset``. Any other ``format``, a ``page`` without ``sitemap`` and
    a ``page`` that is no positive integer answer ``400``.

The JSON index and page:

..  code-block:: json

    {
        "sitemaps": [
            { "sitemap": "pages", "page": 1, "lastModified": "2026-12-01T10:00:00+01:00" },
            { "sitemap": "events", "page": 1, "lastModified": null }
        ]
    }

..  code-block:: json

    {
        "sitemap": "pages",
        "page": 1,
        "totalPages": 1,
        "urls": [
            {
                "loc": "https://www.example.com/about",
                "lastModified": "2026-12-01T10:00:00+01:00",
                "changefreq": "weekly",
                "priority": 0.5
            }
        ]
    }

``lastModified`` is ``null`` where it is unknown; the XML leaves ``lastmod``
out then. Like EXT:seo, the XML leaves out an empty ``changefreq`` and a
``priority`` of 0.

JSON is cached like the other resources (see
:ref:`configuration-caching`); XML is never cached by the API, so cache it on
the frontend or a CDN if crawlers ask often.

Serving sitemap.xml
===================

The XML index links to ``sitemap.xml`` below the base of the language on the
frontend, with the query of the sitemap page:
``https://www.example.com/de/sitemap.xml?sitemap=pages&page=1``. The frontend
answers ``<language base>sitemap.xml`` by passing its query to the API with
``format=xml``, and ``robots.txt`` names the index of each language:

..  code-block:: typescript

    // Astro: src/pages/[...language]/sitemap.xml.ts
    export const GET: APIRoute = async ({ params, url }) => {
        const query = new URLSearchParams({ format: 'xml' });
        for (const name of ['sitemap', 'page']) {
            const value = url.searchParams.get(name);
            if (value !== null) query.set(name, value);
        }
        const prefix = params.language ? `/${params.language}` : '';
        const response = await fetch(`${typo3}${prefix}/_api/headless_sitemap?${query}`);
        return new Response(await response.text(), {
            status: response.status,
            headers: { 'Content-Type': 'application/xml; charset=utf-8' },
        });
    };

The demo (``demo/src/pages/[...language]/sitemap.xml.ts``) does this, and its
tests follow the index to every listed page like a crawler and render it. A
static build reads the JSON index and its pages instead and writes the files
itself.

..  _sitemap-records:

Record sitemaps
===============

A class implementing ``MaikSchneider\TcaApiHeadless\Sitemap\RecordSitemap``
adds the records of a :ref:`resource <extension-points-resources>` as a
sitemap of its own. It is autoconfigured (with ``autoconfigure: true`` in
:file:`Services.yaml`):

..  code-block:: php

    final class EventSitemap implements RecordSitemap
    {
        // Letters, digits, "-" and "_"; not "pages".
        public function key(): string
        {
            return 'events';
        }

        // A TCA API resource.
        public function resource(): string
        {
            return 'calendar_events';
        }

        // A property of the resource's show group with the absolute URL.
        public function urlProperty(): string
        {
            return 'url';
        }
    }

The records are read like the resource reads them: its storage pages, hidden,
scheduled and login-protected records left out for visitors who may not see
them. Like EXT:seo's records sitemap, a language lists the records of that
language and of all languages as they are, without fallback, by uid. The URL
is the property's value, typically a :ref:`RouteProcessor
<extension-points-processors>` column to the detail page; records without a
URL are left out. The last change is the table's ``tstamp`` field, the
priority 0.5.

A site lists the sitemap where it serves the resource (its
``enabledSetting`` and :ref:`tca_api.allowedResources
<tca-api:site-settings>`) and anyone may list its records: a resource whose
``list`` operation needs a role other than ``PUBLIC`` has no sitemap. A
misconfigured sitemap (a duplicate or invalid name, an unknown resource)
answers ``500`` with an exception. Edits of the table flush a cached JSON
sitemap; it expires when one of the records starts or ends.
