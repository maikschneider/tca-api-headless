..  _endpoints-pages:

===============================
Read a page and resolve its URL
===============================

..  code-block:: bash

    curl 'https://cms.example.org/_api/headless_pages/4'

..  code-block:: json

    {
        "uid": 4,
        "title": "About",
        "backend_layout": "pagets__twoColumns",
        "meta": {
            "title": {"page": "About", "document": "Example: About"},
            "robots": "index,follow",
            "canonical": "https://www.example.org/about"
        },
        "regions": {
            "main": [{"uid": 201, "CType": "text", "header": "About us", "bodytext": []}]
        }
    }

Responses are Hydra JSON-LD below the site language's API prefix (``/_api/``
by default); examples here omit unrelated fields. ``headless_pages/{uid}``
delivers standard pages, links and shortcuts (doktype 1, 3, 4) of your site.
See :doc:`/Configuration/Regions` for page fields and region mapping, and
:doc:`Content` for content shapes.

Find a page by path
===================

..  code-block:: bash

    curl 'https://cms.example.org/de/_api/headless_pages?path=/ueber-uns'

..  code-block:: json

    {
        "hydra:totalItems": 1,
        "hydra:member": [
            {"uid": 2, "title": {"page": "Über uns", "document": "Beispiel: Über uns"}}
        ]
    }

``path`` is relative to the request language's base: remove ``/de`` from the
frontend path, not from the API URL. Use ``/`` for the root. Leading/trailing
slashes are optional; case matters. Do not include a query or fragment.
Fetch the returned uid below the same language base in a second request.
Pages are never listed without a path.

Route enhancers resolve detail paths too. The member's ``plugins`` contains
only route arguments allowed by registered domain plugins. Its ``title`` is
the title of that URL, which a page title provider can derive from a record.
See :doc:`/Extending/Records` and :doc:`/Frontend/Index`.

Handle redirects and missing pages
==================================

..  code-block:: json
    :caption: A lookup matched by EXT:redirects

    {
        "hydra:totalItems": 0,
        "hydra:member": [],
        "redirect": {"url": "https://www.example.org/about", "statusCode": 301}
    }

With EXT:redirects installed, a matching redirect wins over a page at the
same path. Matching uses the frontend URL below the request language base;
redirect schedules and hit counters apply. Self-redirects are ignored.
Without EXT:redirects, neither responses nor OpenAPI contain ``redirect``.

..  list-table::
    :header-rows: 1

    *   -   API answer
        -   Meaning
        -   Your frontend
    *   -   ``200`` lookup with ``redirect``
        -   EXT:redirects matched.
        -   Redirect to ``url`` with ``statusCode``.
    *   -   ``200`` lookup with one member
        -   Page found.
        -   Fetch and render it.
    *   -   ``200`` lookup with no member or redirect
        -   No accessible page.
        -   Render ``errorPage`` if present; answer ``404``.
    *   -   ``400`` lookup
        -   Missing, empty or non-string ``path``.
        -   Fix the request.
    *   -   ``404`` page by uid
        -   Missing, inaccessible, wrong-site or unsupported page.
        -   Render ``errorPage`` if present with status ``404``.

To compose a missing page's content, configure a Page error handler:

..  code-block:: yaml
    :caption: config/sites/main/config.yaml

    errorHandling:
      - errorCode: 404
        errorHandler: Page
        errorContentSource: 't3://page?uid=2000'

The API attaches the composed page as ``errorPage`` without changing its own
status. ``errorCode: 404`` takes precedence over ``0``. Only an accessible
same-site page link works; Fluid/PHP handlers and external URLs add no content.
Error pages do not recurse. Successful lookups, redirects and navigation have
no ``errorPage``.

Follow link pages and shortcuts
===============================

..  code-block:: json

    {"uid": 10, "title": "To About", "target": {"uid": 2, "url": "https://www.example.org/about"}}

Link/shortcut pages retain their own fields and content, plus ``target``.
Redirect to ``target.url``; a missing or inaccessible target is ``null`` and
your frontend should answer ``404``. A same-site page target has its uid;
external targets, including pages of another site, have ``uid: null``. Their
content is never delivered. Link/shortcut chains resolve to their final target.

Shortcut modes follow TYPO3. TYPO3 13.4 supports random subpages; TYPO3 14.3
uses the first subpage instead. A cached random target stays until refresh.
TYPO3 14.3 link pages can target pages and sections; TYPO3 13.4 uses the URL
field. Mount points are unsupported; see :doc:`/KnownProblems/Index`.

Render SEO metadata
===================

The response includes ``seo_title``, ``description``, ``no_index``, ``no_follow``,
``canonical_link``, ``og_title``, ``og_description``, ``og_image``,
``twitter_title``, ``twitter_description``, ``twitter_image`` and ``twitter_card``.
``canonical_link`` uses the link shape in :doc:`Content`; social images use
crop variant ``social``, at most 2000 pixels wide, with absolute ``publicUrl``.

Use the derived ``meta`` object for your document head:

..  list-table::
    :header-rows: 1

    *   -   Field
        -   Value
    *   -   ``title``
        -   ``page`` is the first provider title, normally ``seo_title`` then
            ``title``. ``document`` joins it with the site/language website title.
    *   -   ``robots``
        -   ``index``/``noindex`` and ``follow``/``nofollow``.
    *   -   ``canonical``
        -   Web canonical link, otherwise page URL; ``null`` for ``no_index``.
    *   -   ``schema``
        -   schema.org ``WebPage`` with URL, name, language and optional
            description, ``isPartOf`` (the ``WebSite``: language base, website
            title when set, language) and ``breadcrumb`` (a ``BreadcrumbList``
            of ``breadcrumbs``, named by navigation title, else title). Print it
            as JSON-LD.
    *   -   ``alternates``
        -   ``{hreflang, href}`` entries and ``x-default``. Omits unavailable or
            untranslated versions, versions with their own canonical, and all
            entries for ``no_index`` or a single alternate.
    *   -   ``twitter``
        -   ``card``, ``title``, ``description`` and ``images: [{url, alt}]``.
            Empty values are ``null``/``[]``; no Open Graph copying. Without an
            explicit card, any Open Graph/Twitter tag selects ``summary``.

Configure document title order/separator in :doc:`/Configuration/Index`.
TypoScript title options are not parsed. The top-level ``title`` remains the
raw editorial title. All page URLs follow :doc:`/Configuration/FrontendHost`.

Build language switchers and breadcrumbs
========================================

``languages`` lists every enabled site language with ``languageId``, ``locale``,
``hreflang``, ``title``, ``url``, ``available`` and ``active``. Unavailable
versions have ``url: null``. Availability includes page fallbacks, including
``free`` mode with fallbacks; it is not just the presence of a translation.

``breadcrumbs`` runs from the site root to the page, with ``uid``, ``title``,
``nav_title``, ``url`` and ``doktype``. Pages hidden in menus stay in the trail;
non-linkable or inaccessible pages are omitted. Use ``nav_title`` when set,
otherwise ``title``.

Read login-protected pages
==========================

Forward the frontend user's session cookie. Other visitors receive ``404``
for protected pages and no protected content elements. Translations can
restrict access further. See :doc:`/Frontend/Sessions` for cookies and private
responses, and :doc:`/Preview/Index` for unpublished content.
