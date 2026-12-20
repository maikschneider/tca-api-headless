..  _resources:

=========
Resources
=========

All resources live below TCA API's prefix of the site language, ``/_api/`` by
default. Responses are Hydra JSON-LD (``application/ld+json``); the site's
OpenAPI document at ``/_api/openapi.json`` describes them.

Pages
=====

``GET /_api/headless_pages/{uid}``
    A standard page, link or shortcut (doktype 1, 3 or 4) of the requesting
    site, with its properties and media (see `Page properties`_), its SEO
    fields, its meta, its breadcrumb trail, its language versions and its
    content elements grouped by region.

..  code-block:: json
    :caption: GET /_api/headless_pages/4

    {
        "@type": "HeadlessPages",
        "@id": "/_api/headless_pages/4",
        "uid": 4,
        "title": "Composed",
        "nav_title": "",
        "subtitle": "",
        "abstract": null,
        "lastUpdated": null,
        "layout": 0,
        "backend_layout": "default",
        "media": [],
        "slug": "/composed",
        "seo_title": "",
        "description": "A composed page",
        "no_index": 0,
        "no_follow": 0,
        "canonical_link": null,
        "og_title": "",
        "og_description": null,
        "og_image": [],
        "twitter_title": "",
        "twitter_description": null,
        "twitter_image": [],
        "twitter_card": "",
        "categories": [],
        "breadcrumbs": [
            {"uid": 1, "title": "Home", "nav_title": "", "url": "https://example.org/", "doktype": 1},
            {"uid": 4, "title": "Composed", "nav_title": "", "url": "https://example.org/composed", "doktype": 1}
        ],
        "languages": [
            {"languageId": 0, "locale": "en-US", "hreflang": "en-US", "title": "English", "url": "https://example.org/composed", "available": true, "active": true},
            {"languageId": 1, "locale": "de-DE", "hreflang": "de-DE", "title": "German", "url": "https://example.org/de/zusammengesetzt", "available": true, "active": false}
        ],
        "meta": {
            "title": {"page": "Composed", "document": "Composed"},
            "robots": "index,follow",
            "canonical": "https://example.org/composed",
            "schema": {
                "@context": "https://schema.org",
                "@type": "WebPage",
                "url": "https://example.org/composed",
                "name": "Composed",
                "inLanguage": "en-US",
                "description": "A composed page"
            },
            "alternates": [
                {"hreflang": "en-US", "href": "https://example.org/composed"},
                {"hreflang": "de-DE", "href": "https://example.org/de/zusammengesetzt"},
                {"hreflang": "x-default", "href": "https://example.org/composed"}
            ],
            "twitter": {"card": null, "title": null, "description": null, "images": []}
        },
        "regions": {
            "main": [
                {"uid": 201, "CType": "header", "header": "First in main"},
                {"uid": 202, "CType": "div", "header": "Listed fallback"}
            ],
            "left": [
                {"uid": 204, "CType": "header", "header": "Left"}
            ]
        }
    }

A page of another site, a page of another doktype (for example a folder or a
mount point), a page that isn't available in the request language (see
:ref:`resources-languages`) and a missing page answer with the same
``404 Not Found``. A link page or shortcut also tells where it leads, see
`Link pages and shortcuts`_.

..  _resources-page-properties:

Page properties
---------------

Besides the SEO fields, a page sends the core page fields a frontend layout
uses, in the request language:

*   ``nav_title``, ``subtitle``, ``abstract`` (``null`` when never set) and
    ``layout`` as stored, and ``lastUpdated`` as an ISO 8601 date or ``null``.
*   ``backend_layout``: the backend layout the frontend uses for the page, as
    the TypoScript ``data = pagelayout`` returns it. That is the page's own
    backend layout, else the "backend layout (subpages of this page)" of the
    nearest page above it that sets one; ``none`` where the layout is set to
    none, and ``default`` where no page sets one. The value carries the prefix
    of its provider, for example ``pagets__twoColumns``.
*   ``media``: the files of the page's media, the translation's own files in
    another language, as :ref:`images <resources-content-images>`.
*   ``categories``, see :ref:`resources-categories`.

Other page fields, such as ``author``, ``author_email`` or the columns of a
project or extension, are not sent: every field is an explicit choice. A
project adds a field with a TCA API Override, which applies to every site that
serves the resource:

..  code-block:: php
    :caption: EXT:site_package/Configuration/TcaApi/Overrides/HeadlessPages.php

    $GLOBALS['TCA_API']['headless_pages']['columns']['author'] = ['groups' => ['show']];

The OpenAPI document types the added field like TCA API types the column.

..  _resources-lookup:

Page by path
------------

``GET /_api/headless_pages?path={path}``
    Looks up the page the frontend serves at ``path`` and returns it as a
    collection of at most one page with ``@id``, ``uid`` and the ``title`` of
    the URL. Fetch the page itself in a second request, below the same
    language base (``/de/_api/headless_pages/2`` for the example).

``path`` is relative to the base of the site language, so ``/de/ueber-uns``
becomes ``GET /de/_api/headless_pages?path=/ueber-uns``. The site router
resolves it like a frontend request, route enhancers included: the leading and
trailing slash are optional, letter case counts, and in a language without
fallback only its own slugs match. ``/`` is the site root.

..  code-block:: json
    :caption: GET /de/_api/headless_pages?path=/ueber-uns

    {
        "@context": "http://www.w3.org/ns/hydra/context.jsonld",
        "@type": "hydra:Collection",
        "@id": "/_api/headless_pages",
        "hydra:totalItems": 1,
        "hydra:member": [
            {"@type": "HeadlessPages", "@id": "/_api/headless_pages/2", "uid": 2, "title": {"page": "Über uns", "document": "Über uns"}}
        ],
        "hydra:view": {
            "@type": "hydra:PartialCollectionView",
            "hydra:first": "/_api/headless_pages?path=%2Fueber-uns&page=1",
            "hydra:last": "/_api/headless_pages?path=%2Fueber-uns&page=1",
            "hydra:previous": null,
            "hydra:next": null
        }
    }

The ``uid`` is the one of the default language, like in every other response.
A path without a page, or with a page the request may not see (see above, and
login-protected pages below), returns an empty collection. Without a ``path``
(missing, empty or not a single string) the request answers with
``400 Bad Request``: pages are never listed.

A path that a route enhancer of a domain plugin resolves, like the detail URL
of a news record, carries the route arguments the plugin allows as
``plugins``, see :ref:`extension-points-domain-plugins`. Its ``title`` is the
title of the URL (schema ``HeadlessPagesTitle``, see ``meta.title`` below): a
:ref:`page title provider <extension-points-page-title-providers>` may take it
from the record of the route; without one it is the title of the page.

..  _resources-redirects:

Redirects
~~~~~~~~~

With EXT:redirects installed, the lookup first asks it for a redirect of the
path, like the frontend does before it resolves a page: a redirect wins over a
page at the same path. The collection is then empty and carries ``redirect``
(schema ``HeadlessPagesRedirect``) with the absolute target ``url`` and the
``statusCode`` the frontend would send.

EXT:redirects matches the frontend URL of the path, that is the base of the
request language plus ``path`` (``/de/alt`` for
``GET /de/_api/headless_pages?path=/alt``), against the source host and path
of its records, flat or as a regular expression, and applies their schedule,
their targets (pages linked in the request language) and their hit counter
like for a frontend request. A redirect that leads to the path itself is
ignored. Without EXT:redirects, responses and the OpenAPI document have no
``redirect``.

..  code-block:: json
    :caption: GET /_api/headless_pages?path=/old-about

    {
        "@context": "http://www.w3.org/ns/hydra/context.jsonld",
        "@type": "hydra:Collection",
        "@id": "/_api/headless_pages",
        "hydra:totalItems": 0,
        "hydra:member": [],
        "hydra:view": {
            "@type": "hydra:PartialCollectionView",
            "hydra:first": "/_api/headless_pages?path=%2Fold-about&page=1",
            "hydra:last": "/_api/headless_pages?path=%2Fold-about&page=0",
            "hydra:previous": null,
            "hydra:next": null
        },
        "redirect": {"url": "https://example.org/about", "statusCode": 301}
    }

..  _resources-error-pages:

Error pages
~~~~~~~~~~~

A page that is not found carries the error page the site configures for a
``404`` in its ``errorHandling``: the ``404 Not Found`` of
``GET /_api/headless_pages/{uid}`` (schema ``HeadlessPagesNotFound``) and the
empty collection of the path lookup carry it as ``errorPage``, composed like
the page's own response (``HeadlessPagesRead``) in the request language. The
status stays: ``404`` for the page, ``200`` for the lookup. A lookup that
finds a page or a redirect has no ``errorPage``; neither has the navigation.

As in TYPO3's ``Site::getErrorHandler()``, the handler of ``errorCode: 404``
comes first, the one of ``errorCode: 0`` applies otherwise. Only the ``Page``
handler with a page link (``t3://page?uid=…``) delivers content:

..  code-block:: yaml
    :caption: config/sites/main/config.yaml

    errorHandling:
      -
        errorCode: 404
        errorHandler: Page
        errorContentSource: 't3://page?uid=2000'

The error page is left out, and the error answers as before, when the site
configures none, another handler (``Fluid``, ``PHP``) or an external URL, or
when the page is missing, of another site, not visible to the visitor (hidden,
scheduled, login-protected, a doktype the API doesn't deliver) or not served in
the request language (see :ref:`resources-languages`). A page not found never
leads to a second error page, so an error page that is not found itself
answers with a plain ``404``. The frontend renders the error page with
``404``, also for an empty lookup, whose response is ``200``.

..  code-block:: json
    :caption: GET /de/_api/headless_pages/999 (shortened)

    {
        "@context": "http://www.w3.org/ns/hydra/context.jsonld",
        "@type": "hydra:Error",
        "hydra:title": "Not Found",
        "hydra:description": "Resource not found",
        "errorPage": {
            "@id": "/_api/headless_pages/2000",
            "uid": 2000,
            "title": "Seite nicht gefunden",
            "regions": {
                "main": [
                    {"uid": 2000, "CType": "text", "header": "Seite nicht gefunden"}
                ]
            }
        }
    }

SEO fields and meta
-------------------

The page sends the EXT:seo fields ``seo_title``, ``description``, ``no_index``,
``no_follow``, ``canonical_link``, ``og_title``, ``og_description``,
``og_image``, ``twitter_title``, ``twitter_description``, ``twitter_image``
and ``twitter_card`` in the language of the request. ``canonical_link`` is a
:ref:`link <resources-links>`. ``og_image`` and ``twitter_image`` are processed
like EXT:seo's ``og:image`` (crop variant ``social``, at most 2000 pixels wide)
and have an absolute ``publicUrl``.

``meta`` is derived from these fields (schema ``HeadlessPagesMeta``):

``title``
    The resolved title (schema ``HeadlessPagesTitle``):
    ``page`` is the first title the :ref:`page title providers
    <extension-points-page-title-providers>` return, by default ``seo_title``,
    otherwise ``title``; ``document`` is the ``<title>`` of the page, ``page``
    joined with the website title of the site language (or of the site) by
    :confval:`tca-api-headless-pagetitle-separator`, the website title first
    unless :confval:`tca-api-headless-pagetitle-titlefirst` is set. Without a
    website title it is ``page``. These site settings replace TypoScript's
    ``config.pageTitleSeparator`` and ``config.pageTitleFirst``;
    ``config.noPageTitle``, ``config.showWebsiteTitle`` and
    ``config.pageTitle`` are not applied, so a frontend that sets them renders
    another ``<title>``. ``title`` of the page itself stays the raw
    editorial title. The :ref:`path lookup <resources-lookup>` carries the
    title of its URL, which may name the record of a route.

``robots``
    ``index`` or ``noindex``, then ``follow`` or ``nofollow``.

``canonical``
    The ``href`` of ``canonical_link`` (a :ref:`link <resources-links>`),
    otherwise the absolute URL of the page itself in
    the request language. Like EXT:seo, a page with ``no_index`` has none
    (``null``). A canonical link that is no web URL, or a page that isn't
    available in the language, counts as unset.

``schema``
    A schema.org ``WebPage`` as JSON-LD: ``url`` (the canonical URL, or the
    page URL without one), ``name`` (``title.page``),
    ``inLanguage`` and, if set, ``description``.

``alternates``
    The hreflang alternates, ``[{hreflang, href}]``, as the frontend renders
    them with EXT:seo: the :ref:`language versions <resources-languages>` that
    are translated (and the default language), without those that have a
    ``canonical_link`` of their own, plus ``x-default`` for the default
    language. A page with ``no_index`` or with a single alternate has none.

``twitter``
    The Twitter card tags EXT:seo renders: ``title``, ``description`` and
    ``images`` (``[{url, alt}]``, absolute) from the ``twitter_*`` fields,
    ``null`` or ``[]`` where a field is empty; EXT:seo copies no Open Graph
    field into them, X reads those itself. ``card`` is ``twitter_card``,
    otherwise ``summary`` if the page renders any Open Graph or Twitter tag,
    otherwise ``null``. A translation has its own fields, ``twitter_card``
    too.

..  _resources-languages:

Language versions
-----------------

``languages`` lists the page in every enabled language of the site, for a
language switcher (schema ``HeadlessPagesLanguage``): ``languageId``,
``locale``, ``hreflang`` and ``title`` of the site language, the absolute
``url`` of the page in that language, ``available`` and ``active`` (the request
language).

A version is ``available`` where the frontend serves the page in that
language, like its language menu: translated, or falling back along the
language's ``fallbacks``. So an untranslated page is available in a language
with ``fallbackType: fallback`` or with ``free`` and fallbacks, but not with
``strict`` or ``free`` without them; the page's setting to hide it in the
default language or when it is not translated applies too. An unavailable
version has no ``url`` (``null``). The API delivers the page, its path lookup,
its navigation and its forms in exactly the available languages, like the
frontend.

Each version costs about one query; a version that falls back to the default
language one more for its URL.

..  _resources-breadcrumbs:

Breadcrumbs
-----------

``breadcrumbs`` is the trail from the site root down to the page (schema
``HeadlessPagesBreadcrumb``): ``uid``, ``title``, ``nav_title`` (empty when
unset), the absolute ``url`` in the request language and ``doktype``. It
follows the frontend like a rootline menu (``special = rootline``) with
``includeNotInMenu = 1``:

*   Pages hidden in menus stay in the trail: they are still part of the
    visitor's path.
*   Hidden and scheduled pages, pages of other frontend user groups, pages not
    available in the request language (see `Translations`_), folders, spacers
    and backend user sections are left out.
*   Titles and URLs follow the page translations; in a language that falls
    back to the default language, untranslated pages keep their default title.

The trail is built from the rootline the page request reads anyway, so a deep
page costs no extra query per level. Only the URL of an untranslated page in a
language that falls back to the default language costs one query.

..  _resources-shortcut-pages:

Link pages and shortcuts
------------------------

A link page or shortcut (doktype 3 or 4) is delivered with its own fields and
content, plus ``target`` (schema ``HeadlessPagesTarget``): where the frontend
leads the visitor, with ``url`` and ``uid``.

*   A page of the requesting site: ``uid`` and the absolute ``url`` of the
    page in the request language.
*   A URL outside the site: ``uid`` is ``null``, ``url`` the external link
    (``http``, ``https``, ``mailto`` or ``tel``) or the absolute URL of a page
    of another site, on that site's :confval:`frontend base
    <tca-api-headless-frontendbase>` and in its language for the request
    language, like a frontend link to it. The other site's content is never
    delivered.

A shortcut is resolved like in the frontend, for every :guilabel:`Shortcut
mode`: the selected page, the first subpage the frontend's menu keeps, the
parent page, and, on TYPO3 13.4, a random subpage (TYPO3 14 removed this mode
and takes the first subpage), picked for every uncached response: with the
response cache, the target stays the same until the entry is flushed or expires
(:ref:`configuration-caching`). A link page leads to its :guilabel:`Link`
(:guilabel:`URL` on TYPO3 13.4), on TYPO3 14 also to a page and its section.
Shortcuts and links to other shortcuts and links are followed to where the
visitor ends up, even where a TYPO3 14 menu links a link page on the way.

``target`` is ``null`` when the frontend has no target or the requesting site
doesn't deliver it: a hidden or scheduled page, a page the visitor's groups may
not see (also through a parent page), a page that isn't available in the
request language, a page type other than standard page (for example a folder),
a link without URL, or shortcuts and links that lead to each other. Other
pages have no ``target``.

..  code-block:: json
    :caption: GET /de/_api/headless_pages/1501 (excerpt)

    {
        "uid": 1501,
        "title": "Zur Seite",
        "target": {"uid": 1510, "url": "https://example.org/de/verknuepfungen/ziel"}
    }

A static frontend redirects from the page to ``target.url``, and answers
``404 Not Found`` without a target. :ref:`Navigation <resources-navigation>`
entries carry the same ``target``.

Mount points (doktype 7) are not supported: they answer with
``404 Not Found`` like other doktypes.

Regions
-------

``regions`` maps region names to the visible content elements of the page in
the language of the request, in their backend order. Region names come from the
page's backend layout or the site setting :confval:`tca-api-headless-regions`;
``colPos`` is not sent. A page without content has an empty object.
Content elements of the site's :confval:`content types
<tca-api-headless-contenttypes>` carry the columns of their type; types allowed
by :confval:`tca-api-headless-fallbackctypes` carry ``uid``, ``CType`` and
``header`` only, all other types are left out.

Translations
~~~~~~~~~~~~

How content follows the request language depends on the site language's
``fallbackType``:

``strict`` and ``fallback``
    Content elements of the default language (and of all languages) with the
    translation of the request language. ``strict`` leaves out untranslated
    elements, ``fallback`` keeps them in the default language. ``uid`` is the
    one of the default language.

``free``
    The content elements of the request language (and of all languages) as
    they are, in their own backend order, whether translated from the default
    language or not. ``uid`` is the one of the element itself. A page without
    a translation in the request language is only delivered when it is
    available through the language's fallbacks (see
    :ref:`resources-languages`); falling back to the default language, it has
    the default language's content and title.

Navigation titles and URLs follow the page translations in every mode.
Untranslated pages are listed only if the language isn't ``strict`` and falls
back to the default language (``fallbacks``).

Login-protected pages
---------------------

Pages and content elements restricted to frontend user groups (:guilabel:`Access`
tab) are delivered like in the frontend: a page to the members of one of its
groups, also when a parent page extends its groups to subpages, and a content
element only to members of its groups. A translation with groups of its own
restricts the page or content element in its language further. Send the
frontend user's session cookie with the request. For everybody else the page
answers with ``404 Not Found`` and the content element is left out.

Below a hidden or scheduled page that extends to subpages, pages answer with
``404 Not Found`` as well, like in the frontend. A :ref:`preview <preview>`
shows hidden and scheduled pages and content.

..  _resources-navigation:

Navigation
==========

``GET /_api/headless_navigation/{uid}``
    A page of the requesting site with its absolute ``url`` in the request
    language and its subpages as ``children``, down to
    :confval:`tca-api-headless-navigation-depth` levels. Every entry has
    ``title``, ``nav_title``, ``slug``, ``doktype``, ``url``, ``current``,
    ``active``, ``hasSubpages`` and ``children`` (empty on the last level).
    The same rules as for pages apply to the requested page, its availability
    in the request language included.

``GET /_api/headless_navigation/{uid}?depth=3``
    The same with the given number of levels, e.g. a deeper tree for a
    sitemap. A depth above :confval:`tca-api-headless-navigation-maxdepth` is
    capped to it; a depth that is not a positive integer answers with
    ``400 Bad Request``.

``GET /_api/headless_navigation/{uid}?current=71``
    The same with the state of the page the visitor is on, like the ``CUR``
    and ``ACT`` states of a frontend menu: ``current`` is true for that page,
    ``active`` for it and its ancestors, both also for a shortcut leading to
    such a page. The page needn't be in the tree: an ancestor of a page
    hidden in menus or below the last level is still active. A page this
    endpoint doesn't deliver (another site, hidden, scheduled, for other user
    groups, not available in the request language) is ignored, and the
    response equals the one without ``current``; a value that is not a
    positive integer answers with ``400 Bad Request``. Each current page is
    cached on its own.

..  code-block:: json
    :caption: GET /de/_api/headless_navigation/70?current=71

    {
        "@type": "HeadlessNavigation",
        "@id": "/_api/headless_navigation/70",
        "uid": 70,
        "title": "Navigation",
        "nav_title": "",
        "slug": "/navigation",
        "doktype": 1,
        "url": "https://example.org/de/navigation",
        "current": false,
        "active": true,
        "hasSubpages": true,
        "children": [
            {
                "@type": "HeadlessNavigation",
                "@id": "/_api/headless_navigation/71",
                "uid": 71,
                "title": "Produkte",
                "nav_title": "Unsere Produkte",
                "slug": "/navigation/produkte",
                "doktype": 1,
                "url": "https://example.org/de/navigation/produkte",
                "current": true,
                "active": true,
                "hasSubpages": true,
                "children": []
            }
        ]
    }

Subpages are listed like in a frontend menu, in the order of the page tree:
standard pages, links and shortcuts (doktype 1, 3, 4) that are visible now and
not hidden in menus, in the request language (titles and URLs of the
translation), and login-protected pages only for members of their groups. A
left-out page hides its subpages, too. The page trees of other sites are left
out. ``url`` is the page's own URL, also for links and shortcuts, which carry
their ``target`` as well, like a page (see :ref:`resources-shortcut-pages`):
a menu links ``target.url``. Entries with a ``null`` target lead nowhere the
site delivers; the frontend menu leaves most of them out or shows them
without a link. ``target`` is where an entry leads, not the HTML ``target``
attribute of its link: the page field :guilabel:`Link target` is not sent.

``hasSubpages`` tells whether the page has subpages listed by these rules,
whatever the depth: above the last level it equals ``children`` not being
empty, on the last level ``children`` is empty while ``hasSubpages`` may be
true, e.g. to show an expand control that requests the page's own navigation.
A page with only hidden, scheduled, login-protected, untranslated or
not-in-menu subpages has ``false``.

Spacers (doktype 199) are left out with their subpages, unless the site
setting :confval:`tca-api-headless-navigation-spacers` lists them. A spacer
entry has ``url: null`` and no ``target``, is never ``current`` (a spacer as
``current`` is ignored) and can't be requested as a navigation root
(``404 Not Found``); its subpages are listed like any others, and it is
``active`` when the current page is below it. Menu content elements never
list spacers.

The tree is read with one query per level, plus one for the translations in
other languages than the default. When the tree reaches the last level, the
subpages of all its pages are read with one more query for ``hasSubpages``.
The targets of all its link pages and shortcuts are resolved together, with a
few queries per step of their chains, not per entry. A current page costs a
few more queries, whatever the size of the tree.

..  _resources-bootstrap:

Bootstrap
=========

``GET /_api/headless_bootstrap``
    What a frontend loads once at its start, in the request language, in one
    cacheable request: the site, its languages, its navigations and the
    settings it lists.

..  code-block:: json
    :caption: GET /de/_api/headless_bootstrap

    {
        "site": {"identifier": "main", "rootPageId": 1, "websiteTitle": "Beispiel", "frontendBase": "https://example.org/"},
        "languages": [
            {"languageId": 0, "locale": "en-US", "hreflang": "en-US", "title": "English", "navigationTitle": "English", "base": "https://example.org/", "fallbacks": []},
            {"languageId": 1, "locale": "de-DE", "hreflang": "de-DE", "title": "German", "navigationTitle": "Deutsch", "base": "https://example.org/de/", "fallbacks": [0]}
        ],
        "navigations": {
            "main": {"@type": "HeadlessNavigation", "@id": "/_api/headless_navigation/1", "uid": 1, "title": "Start", "url": "https://example.org/de/", "children": []}
        },
        "settings": {"tca_api_headless.navigation.maxDepth": 5}
    }

``site``
    Its identifier, root page, website title (of the request language, else
    of the site; ``null`` without one, like the frontend's title tag) and its
    base on the :confval:`frontend base <tca-api-headless-frontendbase>`.

``languages``
    The enabled languages of the site with their bases on the frontend base
    and the languages they fall back to. Which languages a page exists in is
    part of the page, see :ref:`resources-languages`.

``navigations``
    The navigations :confval:`tca-api-headless-bootstrap-navigations` names,
    each exactly as ``GET /_api/headless_navigation/{uid}`` answers it without
    ``current`` (shortened above): ``current`` and ``active`` are always
    false, a frontend derives them from the page it shows, e.g. from its
    ``breadcrumbs``. A navigation whose page the request language doesn't
    deliver is ``null``, and so is every navigation on a site that doesn't
    serve ``headless_navigation`` to anyone (disabled, left out of
    ``tca_api.allowedResources`` or with a non-public ``show`` role), also for
    logged-in visitors. Like the navigation, it shows login-protected pages
    to members of their groups only, and the response is cached per group.

``settings``
    The site settings :confval:`tca-api-headless-bootstrap-settings` lists,
    by key; ``null`` for a setting that isn't set. None by default.

The bootstrap takes no parameters and carries nothing about the visitor
beyond the pages a navigation shows: the session stays with
:ref:`login`. The site sections cost no query, each navigation at most what
its own request costs. Previews (:ref:`preview`) apply to the navigations.

..  _resources-content:

Content
=======

``headless_content`` is the catalog of content types: text, text &
media, text & images, images, header, bullet list, table, file links, HTML,
shortcuts and the core menus (``text``, ``textmedia``, ``textpic``, ``image``,
``header``, ``bullets``, ``table``, ``uploads``, ``html``, ``shortcut``, the
``menu_*`` types of :ref:`resources-menus`), plus the types a
project adds. A site delivers the types of its
:confval:`tca-api-headless-contenttypes`, by default the built-in ones. Each
type has its own schema in the site's OpenAPI document, discriminated by
``CType``, with the catalog's columns that its backend form shows. For the
built-in types these are:

*   ``header`` on every type; ``header_layout``, ``header_position``,
    ``header_link`` (a :ref:`link <resources-links>`) and ``subheader`` on all
    types except ``html`` and ``shortcut``, whose forms have no such fields.
*   The appearance fields ``layout``, ``frame_class``, ``space_before_class``
    and ``space_after_class`` on every type, as the values stored in the
    database.
*   Files in ``assets`` (``textmedia``), ``image`` (``textpic``, ``image``) and
    ``media`` (``uploads``, see :ref:`resources-file-links`). ``assets`` and
    ``image`` are :ref:`images <resources-content-images>`.
*   The gallery fields ``imageorient``, ``imagecols``, ``imagewidth``,
    ``imageheight``, ``imageborder`` and ``image_zoom`` on ``textmedia``,
    ``textpic`` and ``image``, as stored.
*   ``categories`` on every type, see :ref:`resources-categories`.

The resource has no endpoint of its own; requests to it answer with
``405 Method Not Allowed``. Content elements are delivered inside a page's
``regions``, without ``@id`` and ``@type``.

..  _resources-content-images:

Images
------

``assets`` and ``image`` send each file with absolute URLs, its metadata (the
reference's title, alternative text and description, else the file's, and the
file's copyright) and in ``variants`` the image to render per crop variant: a
``fallback`` in the format of the original, scaled down to
:confval:`tca-api-headless-images-maxwidth`, and per format of
:confval:`tca-api-headless-images-formats` a ``srcset`` of the
:confval:`tca-api-headless-images-widths` up to the fallback's width. Files
that are no images (videos, online media, PDFs) have no variants, see
:ref:`resources-content-media` for how to play them; SVG images
keep their intrinsic dimensions and have no ``sources``. The OpenAPI document
types them as ``HeadlessImage``. A raster variant that the graphics backend
cannot scale to ``maxWidth`` is omitted and an error is logged; a source whose
format or width could not be produced is omitted too.

..  code-block:: json

    {
        "uid": 3,
        "name": "landscape.jpg",
        "extension": "jpg",
        "publicUrl": "https://cms.example.org/fileadmin/landscape.jpg",
        "mimeType": "image/jpeg",
        "fileSize": 38666,
        "metadata": {"title": "Evening", "alternative": "Landscape", "description": null, "copyright": null},
        "variants": {
            "default": {
                "fallback": {"url": "https://cms.example.org/fileadmin/_processed_/6/2/csm_landscape_1e9aff5e31.jpg", "width": 2560, "height": 1707},
                "sources": [
                    {"format": "webp", "srcset": [
                        {"url": "https://cms.example.org/fileadmin/_processed_/6/2/csm_landscape_4893a18bc5.webp", "width": 640},
                        {"url": "https://cms.example.org/fileadmin/_processed_/6/2/csm_landscape_6e5a198407.webp", "width": 2560}
                    ]}
                ]
            }
        },
        "media": null
    }

The variants are the crop variants the reference stores, or ``default``
(uncropped) when it stores none. A column of a project's resource can name
the one variant to send with TCA API's ``image.cropVariant``; a variant the
reference doesn't store is the uncropped image. Other ``image`` options don't
apply.

..  code-block:: php
    :caption: EXT:site_package/Configuration/TcaApi/Overrides/HeadlessContent.php

    use MaikSchneider\TcaApiHeadless\Processing\ResponsiveImageProcessor;

    $GLOBALS['TCA_API']['headless_content']['columns']['tx_site_hero'] = [
        'groups' => ['list', 'show'],
        'processor' => ResponsiveImageProcessor::class,
        'image' => ['cropVariant' => 'hero'],
    ];

Images are processed when a page is first composed, like the frontend
processes them when it first renders a page, and then come from the response
cache. Editing the metadata of an image (its translation too) flushes the
cached pages that show it. A static frontend renders a variant as
``<picture>`` without processing images itself:

..  code-block:: html
    :caption: Astro template (expressions are escaped by the template engine)

    ---
    const variant = image.variants.default ?? Object.values(image.variants)[0];
    ---
    {variant && <picture>
      {variant.sources.map((source) => (
        <source type={`image/${source.format}`} sizes={sizes}
          srcset={source.srcset.map((candidate) => `${candidate.url} ${candidate.width}w`).join(', ')} />
      ))}
      <img src={variant.fallback.url} width={variant.fallback.width} height={variant.fallback.height}
        alt={image.metadata.alternative ?? ''} loading="lazy" />
    </picture>}

``sizes`` is the frontend's decision, e.g. from the gallery fields:
``imagewidth`` is the width the editor set (``0``: none) and ``imagecols`` the
number of columns. ``imageorient`` places the gallery like
fluid_styled_content's ``ce-<horizontal> ce-<vertical>`` classes:

======  ==========  ========  ===============
Value   Horizontal  Vertical  Text wraps
======  ==========  ========  ===============
0       center      above     \-
1       right       above     \-
2       left        above     \-
8       center      below     \-
9       right       below     \-
10      left        below     \-
17      right       in text   yes
18      left        in text   yes
25      right       in text   no
26      left        in text   no
======  ==========  ========  ===============

``imageborder`` and ``image_zoom`` (enlarge on click) are ``0`` or ``1``.
Unset ``imagewidth`` and ``imageheight`` are ``0``, including TYPO3 14's
nullable fields.

..  _resources-content-media:

Video, audio and online media
-----------------------------

Every file of ``assets``, ``image`` and the page ``media`` has ``media``: how
to play it, following core's media renderers, or ``null`` for any other file.

*   A video core plays in a ``<video>`` tag (MP4, WebM, Ogg, M4V) is
    ``{type: "video", sources, poster, autoplay, loop, muted, controls}``, an
    audio file core plays in an ``<audio>`` tag (MP3, WAV, Ogg)
    ``{type: "audio", sources, autoplay, loop, muted, controls}``. ``sources``
    holds the file's absolute URL and MIME type. TYPO3 stores only
    ``autoplay`` (the file reference's field); the other flags are what core
    renders: an autoplaying video is muted, ``loop`` is ``false`` and
    ``controls`` ``true``. ``poster`` is ``null`` unless a :ref:`video poster
    provider <extension-points-media>` has one.
*   A YouTube or Vimeo video is ``{type: "external", provider, id, url,
    embedUrl}``: ``provider`` is the online media helper's file extension
    (``youtube``, ``vimeo``), ``url`` the video's page at the provider and
    ``embedUrl`` the player core embeds, from ``youtube-nocookie.com`` and
    with Vimeo's ``dnt=1``, autoplaying (and muted) when the reference says so.
    The API sends no iframe markup. Online media of another helper need an
    :ref:`online media provider <extension-points-media>`; without one, the
    file fails like any processor error: it is left out and an error is logged,
    and in TCA API's debug mode the response fails.

Other files, like QuickTime videos or AAC audio, which core plays in no tag,
have no descriptor. The OpenAPI document types the descriptors as
``HeadlessVideo``, ``HeadlessAudio`` and ``HeadlessExternalMedia``.

..  code-block:: json

    {
        "type": "external",
        "provider": "youtube",
        "id": "M7lc1UVf-VE",
        "url": "https://www.youtube.com/watch?v=M7lc1UVf-VE",
        "embedUrl": "https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?autohide=1&controls=1"
    }

Consent and the Content Security Policy are the frontend's job: loading an
``embedUrl`` sends a request to the provider. Ask for consent before it (for
example with a link to ``url`` until the visitor agrees), and allow the
provider's player in the frontend's ``frame-src``. The API's own CSP doesn't
apply to the frontend.

..  _resources-content-project-types:

Project content types
---------------------

A project adds its own content types to the catalog with a TCA API
:ref:`override <tca-api:configuration-overrides>` in its site package: the
``CType`` in ``recordTypes.include`` and every column it may send in
``columns``. Columns stay explicit: a column the type's form shows but the
catalog doesn't declare is not sent. The columns work as everywhere in TCA API:
:ref:`processors <tca-api:column-processors>`, :ref:`embedded relations
<tca-api:relations>` (also inline child records, typically with
``embed.columns``), files and links.

..  code-block:: php
    :caption: EXT:site_package/Configuration/TcaApi/Overrides/HeadlessContent.php

    use Vendor\SitePackage\Api\TagListProcessor;

    $GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'site_teaser';
    $GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'site_accordion';
    $GLOBALS['TCA_API']['headless_content']['columns'] += [
        'tx_site_tags' => ['groups' => ['list', 'show'], 'processor' => TagListProcessor::class],
        'tx_site_topics' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title']]],
        'tx_site_items' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title', 'bodytext']]],
    ];

The catalog is shared by every site; each site delivers the types it lists, so
two sites can publish different types and columns from one catalog:

..  code-block:: yaml
    :caption: config/sites/<identifier>/settings.yaml

    tca_api_headless:
      contentTypes:
        - text
        - site_teaser
        - site_accordion
        - shortcut

The OpenAPI document of the site gets a schema per listed type
(``HeadlessContentSiteTeaserRead`` …) in the ``CType`` discriminator, so
generated clients narrow on the project's types too. TCA API types a
processor's output only for its own processors: describe the output of a
project processor in a ``ModifyOpenApiDocumentEvent`` listener, by changing the
column in the type schemas that ``HeadlessContentRead``'s discriminator mapping
points to. ``bodytext`` gets the extension's ``BodytextProcessor`` and is
Portable Text on a project type; other rich text columns get it with
``RichTextProcessor``, see :ref:`extension-points-processors`. Hidden,
scheduled and login-protected elements, translations, preview and the response
cache treat project types like built-in ones; editing an embedded record
flushes the cached pages that show it, and a cached page expires when a record
of an embedded table starts or ends. Content types and resources of other
extensions use the same :ref:`extension points <extension-points>`.

..  note::

    Inline child records are embedded in the order TCA API reads them, which
    doesn't follow ``foreign_sortby`` yet
    (`tca-api#360 <https://github.com/maikschneider/tca-api/issues/360>`__).

..  _resources-flexform:

FlexForm values
---------------

The FlexForm of a content type (``pi_flexform``) is never sent as stored: a
type whose form shows it sends ``pi_flexform`` as ``null``, unless a
FlexForm mapping of the type names the values to send. A mapping is a class
implementing ``MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMapping``; it is
registered as a service automatically (``autoconfigure``):

..  code-block:: php
    :caption: EXT:site_package/Classes/Api/TeaserFlexForm.php

    use MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMapping;

    final class TeaserFlexForm implements FlexFormMapping
    {
        public function contentType(): string
        {
            return 'site_teaser';
        }

        public function fields(): array
        {
            return [
                'title' => ['path' => 'settings.title', 'type' => 'string'],
                'limit' => ['path' => 'settings.limit', 'type' => 'integer'],
                'layout' => ['path' => 'settings.layout', 'type' => 'string', 'values' => ['cards', 'list']],
                'showDate' => ['path' => 'settings.showDate', 'type' => 'boolean'],
                'link' => ['path' => 'settings.link', 'type' => 'link'],
                'intro' => ['path' => 'settings.intro', 'type' => 'richText'],
                'image' => ['path' => 'settings.image', 'type' => 'files'],
            ];
        }
    }

Each key is the name the value is sent under, ``path`` the field of the
type's FlexForm data structure, on whichever sheet defines it. Fields the
mapping doesn't name are not sent.

..  list-table::
    :header-rows: 1
    :widths: 20 80

    *   -   ``type``
        -   Value
    *   -   ``string``, ``integer``, ``number``, ``boolean``
        -   The stored value as this type, ``null`` when the FlexForm doesn't
            store it (an empty value is ``null`` too, except for strings).
            ``string`` and ``integer`` take an optional list of allowed
            ``values``, sent as ``enum``.
    *   -   ``link``
        -   A :ref:`link <resources-links>` or ``null``.
    *   -   ``richText``
        -   Portable Text, see :ref:`resources-bodytext`.
    *   -   ``files``
        -   The files of a field of type ``file``, a list of TCA API's
            ``FileObject``.

A translated content element sends the values of its own FlexForm and its own
files. The type's schema in the OpenAPI document describes the mapped values;
a type without mapping has ``pi_flexform: null``.

A mapping without fields, one that names a field the data structure doesn't
have or has on more than one sheet, an unknown ``type``, ``files`` of a field
that isn't of type ``file``, or two mappings of one content type make the
OpenAPI document fail. Like a stored FlexForm that is no valid XML or holds a
value that doesn't match its ``type`` or ``values``, it sends ``pi_flexform``
as ``null`` and logs a TCA API column processing error; with
``tca_api.debugMode`` the request fails.

..  _resources-shortcut:

Shortcuts
---------

A ``shortcut`` element (:guilabel:`Insert records`) sends the content elements
it references as ``records``, in the order of its :guilabel:`Items` field and
with the same schemas as the content of a region. They are read like region
content: in the request language, visible now, granted to the frontend user's
groups, on a page the visitor may access in the request language (also through
parent pages that extend their restrictions to subpages), and of a content
type of the site or of :confval:`tca-api-headless-fallbackctypes`; other
references are left out. In a ``free`` language the referenced elements are
sent as they are, whatever their language.

A shortcut doesn't contain itself or a shortcut it is part of, and shortcuts
nest three levels deep: a shortcut below that has empty ``records``. All
shortcuts of a page and level are read together, so a page with many shortcuts
costs a constant number of queries per nesting level.

..  code-block:: json
    :caption: A shortcut to a hidden element and an element of a fallback type

    {
        "uid": 903,
        "CType": "shortcut",
        "header": "Shared",
        "layout": 0,
        "frame_class": "default",
        "space_before_class": "",
        "space_after_class": "",
        "records": [
            {"uid": 916, "CType": "div", "header": "Listed fallback type"}
        ]
    }

..  _resources-containers:

Containers
----------

With `b13/container <https://extensions.typo3.org/extension/container>`__
installed, a container element sends the content of its grid columns as
``regions``, like a page: by region, each in the order of the sorting field.
A container type joins the catalog like a
:ref:`project content type <resources-content-project-types>`, and a site lists
it in :confval:`tca-api-headless-contenttypes`; a container of a fallback type
is sent without its content. A region is named by the ``identifier`` of the
grid column, a key b13/container passes through, or by its ``colPos`` when it
has none:

..  code-block:: php
    :caption: EXT:site_package/Configuration/TCA/Overrides/tt_content.php

    use B13\Container\Tca\ContainerConfiguration;
    use B13\Container\Tca\Registry;
    use TYPO3\CMS\Core\Utility\GeneralUtility;

    GeneralUtility::makeInstance(Registry::class)->configureContainer(new ContainerConfiguration(
        'site_columns',
        'Two columns',
        '',
        [[
            ['name' => 'Left', 'colPos' => 201, 'identifier' => 'left'],
            ['name' => 'Right', 'colPos' => 202, 'identifier' => 'right'],
        ]],
    ));

..  code-block:: json
    :caption: A two-column container with a nested container

    {
        "uid": 2001,
        "CType": "site_columns",
        "header": "Columns",
        "regions": {
            "left": [
                {"uid": 2002, "CType": "text", "header": "Left", "bodytext": []},
                {"uid": 2003, "CType": "site_section", "header": "Nested", "regions": {"210": []}}
            ],
            "right": []
        }
    }

The content of a container is read like the content of its page: in the
request language, visible now, granted to the frontend user's groups, and in a
preview with its workspace versions. A translated container holds the
translations of the default-language container's content; in a ``free``
language it holds the content of its own language that belongs to it or to the
container it translates. Content of a container is sent only in its regions,
never in the regions of the page; content in a column the grid doesn't define is
left out.

Containers nest ten levels deep (a container below has empty regions) and
never contain an element they are part of. The content of all containers comes
from the content of their page, which is read once, so containers and nesting
cost no queries. A container that a shortcut references on another page costs
one read of that page's content per nesting level, for all such containers
together. Editing the content of a container flushes the cached pages that
show it.

In the OpenAPI document, the schema of a container type has ``regions`` with a
property per region, each with the same items as the regions of a page.

..  _resources-menus:

Menus
-----

The menu content elements of the TYPO3 core send their items as ``menu``,
selected like fluid_styled_content's data processors select them, without
TypoScript. Without selected pages, the menus of pages start at the page they
are shown on, ``menu_sitemap`` at the site root; categorized menus select by
category.

..  list-table::
    :header-rows: 1

    *   -   ``CType``
        -   ``menu`` (item schema)
    *   -   ``menu_pages``
        -   The selected pages, in their order (``HeadlessMenuPage``).
    *   -   ``menu_subpages``
        -   The subpages of the selected pages (``HeadlessMenuPage``).
    *   -   ``menu_abstract``
        -   The subpages with their ``abstract`` (``HeadlessMenuAbstractPage``).
    *   -   ``menu_sitemap``
        -   The site's pages, seven levels deep, as ``children``
            (``HeadlessMenuSitemapPage``).
    *   -   ``menu_sitemap_pages``
        -   The subpages of the selected pages, seven levels deep
            (``HeadlessMenuSitemapPage``).
    *   -   ``menu_section``
        -   The selected pages, else the page itself (or the page it shows the
            content of, even when hidden in menus), with ``sections``
            (``HeadlessMenuSectionPage``).
    *   -   ``menu_section_pages``
        -   The subpages with ``sections`` (``HeadlessMenuSectionPage``).
    *   -   ``menu_recently_updated``
        -   Up to ten of the selected pages and their subpages changed in the
            last seven days, the latest first, without pages excluded from
            search (``HeadlessMenuPage``).
    *   -   ``menu_related_pages``
        -   Up to ten pages of the site with a keyword of the selected page in
            their keywords (also within a word, like the frontend), by title,
            without pages excluded from search (``HeadlessMenuPage``).
    *   -   ``menu_categorized_pages``
        -   The pages in the selected categories by the selected category
            field, by title (``HeadlessMenuPage``).
    *   -   ``menu_categorized_content``
        -   The content elements of the site in the selected categories, by
            their sorting, with the ``url`` of their page
            (``HeadlessMenuContent``).

A page item has ``uid``, ``title``, ``nav_title``, ``doktype`` and ``url``, and
link pages and shortcuts their ``target`` like a navigation entry (see
:ref:`resources-shortcut-pages`). The ``sections`` of a page are its content
elements marked for section menus (:guilabel:`Show in section menus`), of any
type, as ``uid``, ``CType`` and ``header``: link them as ``#c<uid>``.

..  code-block:: json
    :caption: A menu of subpages with a shortcut

    {
        "uid": 6101,
        "CType": "menu_subpages",
        "header": "Subpages",
        "menu": [
            {"uid": 6001, "title": "Alpha", "nav_title": "", "doktype": 1, "url": "https://example.org/menus/alpha"},
            {"uid": 6007, "title": "To alpha", "nav_title": "", "doktype": 4, "url": "https://example.org/menus/to-alpha",
                "target": {"uid": 6001, "url": "https://example.org/menus/alpha"}}
        ]
    }

Pages are read like the :ref:`navigation <resources-navigation>`: in the
request language, without pages hidden in menus (except the page of
``menu_section`` and the pages of categorized content) or unavailable in the
request language, of the navigation's page types, and only pages a visitor can
open: visible, granted to the frontend user's groups, also through parent pages
that extend their restrictions to subpages, and of the requesting site. Sections
and categorized content elements are read like the content of the page the
menu is on. The frontend's menus are the reference: they select the same pages
and content elements in the same order for every language mode and frontend
user; a page the frontend lists without a link, because the visitor cannot open
it, is left out.

The menus of a page share their reads: their pages, their subpages of one depth
(subpages or sitemaps), shortcut targets and sections are each read once for
all menus, not per menu. A menu that searches (recently updated, related or
categorized pages, categorized content) adds its own search queries (see
:ref:`performance`).

Other content types named ``menu_*`` are not part of the catalog; an extension
adds them like any :ref:`project content type <resources-content-project-types>`
and describes their output with the :ref:`extension points <extension-points>`.

..  _resources-file-links:

File links
----------

``media`` of a file links element (``uploads``) lists its referenced files
followed by the files of its file collections (``file_collections``, not sent)
in their order, each file once, in the order the frontend lists them: sorted
by ``filelink_sorting`` (name, extension, type, size, creation date,
modification date or title) and ``filelink_sorting_direction`` like
fluid_styled_content, or as listed when the element sets no sorting. Both
fields are already applied and not sent. A file's ``metadata.title`` is the
title of its reference, else the title of the file's metadata in the request
language.

All file collection types of TYPO3's ``FileCollectionRegistry`` are read: a
static collection lists its file references (with their titles and
descriptions), a folder collection the files of its folder (and its subfolders
with ``recursive``), a category collection the files whose metadata has its
category, and a collection type an extension registers its items. Collections
are read as stored in the element, with the request's restrictions: hidden,
scheduled and deleted collections list nothing, and neither does a collection
whose folder or type doesn't exist (logged as a warning). Only files of public
storages are listed.

The display settings are sent as stored: ``filelink_size`` (1 = show the
file's ``fileSize``), ``uploads_description`` (1 = show
``metadata.description``), ``uploads_type`` (0 = no icon, 1 = an icon of the
file type by ``extension``, 2 = a thumbnail; the API sends no processed
thumbnail, only ``publicUrl`` and ``mimeType``) and ``target`` (the link
target of the files, ``''`` by default). The fields are the same on TYPO3 13.4
and 14.3.

A cached page is flushed when a file links element on it or the metadata of
one of its files is edited and, on TYPO3 14 with core's
``frontend.cache.autoTagging`` feature, when one of its files changes
(renamed, replaced, moved or deleted). It is also flushed when one of its
collections or a reference of a static one is edited and, for category
collections, when any file metadata or category is edited, and it expires
when a collection starts or ends. A file added to the folder of a folder
collection appears once the cached page expires or the cache is flushed, like
on the frontend.

..  _resources-bodytext:

Body text
---------

``bodytext`` contains HTML only for ``html`` elements. Its shape depends on
``CType``, as the OpenAPI document describes per type:

``text``, ``textmedia``, ``textpic``
    Rich text as `Portable Text <https://www.portabletext.org/specification/>`__
    (schema ``PortableText``): paragraphs, headings ``h1`` to ``h6``, block
    quotes and nested bullet or numbered lists; the decorators ``strong``,
    ``em``, ``underline``, ``strike-through``, ``sup``, ``sub`` and ``code``;
    links as ``link`` annotations. Other markup is reduced to its text;
    scripts and styles are dropped, and no class, style or other attribute is
    sent.

    A ``pre`` element around a single ``code`` element (the code block of
    CKEditor) becomes a ``code`` block (schema ``PortableTextCode``) instead
    of a ``block``: ``code`` is its text with every line break and indentation
    kept (only trailing whitespace is dropped), and never markup; ``language``
    is taken from a ``language-<name>`` class of the ``code`` element and is
    absent without one. Inside a list item it ends the item, like a nested
    list; text after it continues as another item. Any other ``pre`` stays a
    ``block`` with its whitespace kept.

    ..  code-block:: json

        {"_type": "code", "_key": "k5", "language": "yaml", "code": "tca_api_headless:\n    enabled: true"}

    A ``table`` becomes a ``table`` block (schema ``PortableTextTable``) with
    its ``rows`` in document order. A row is a header row (``header``) in
    ``thead``; a cell is a header cell (``header``) if it is a ``th``, in a
    header row or as a header column, and has ``colSpan`` and ``rowSpan``
    (read like a browser reads the attributes, 1 without one; a row span ends
    with its ``thead``, ``tbody`` or ``tfoot``, and ``rowspan="0"`` spans the
    rest of it). Cells, and the optional
    ``caption`` (the ``caption`` of the table or the ``figcaption`` of a
    ``figure`` around it, CKEditor's table caption), carry ``markDefs`` and
    ``children`` like a ``block``; paragraphs or lists inside a cell become
    lines. Inside a list item a table ends the item, like a code block.

    ..  code-block:: json

        {"_type": "table", "_key": "k7", "caption": {"markDefs": [], "children": [{"_type": "span", "_key": "k27", "marks": [], "text": "Formulas"}]},
         "rows": [{"_key": "k8", "header": true, "cells": [{"_key": "k9", "header": true, "colSpan": 1, "rowSpan": 1, "markDefs": [],
           "children": [{"_type": "span", "_key": "k10", "marks": [], "text": "Element"}]}]}]}

``bullets``
    One string per line (schema ``HeadlessBulletList``). For a definition list
    (``bullets_type`` 2) each line is an object with ``term`` and
    ``definition``.

``table``
    Rows of cells, read with the delimiter, enclosure (double quotes when the
    element sets none, like fluid_styled_content) and column count of the
    content element (schema ``HeadlessTable``). ``head`` holds the header row
    when ``table_header_position`` is 1, ``foot`` the last row when the
    element has a table footer; both are empty otherwise. A blank line is a
    row of empty cells, like in the frontend. ``table_caption``,
    ``table_header_position`` (2 = first column of every row) and
    ``table_class`` (the stored value of the table class select, ``''`` by
    default, ``striped`` or ``bordered`` in core, the frontend's
    ``ce-table-<value>``) are sent as well. ``table_delimiter``,
    ``table_enclosure``, ``cols`` and ``table_tfoot`` are already applied to
    the rows and not sent. The fields are the same on TYPO3 13.4 and 14.3.

``html``
    The HTML as the editor entered it (schema ``HeadlessHtml``), neither
    escaped nor sanitized, like the frontend outputs it. Render it only if you
    trust the editors who may create HTML elements.

Link annotations are :ref:`links <resources-links>` with ``_key`` and
``_type``; ``target`` and ``title`` come from the ``a`` element. A link that
doesn't resolve keeps its text without annotation.

..  code-block:: json
    :caption: bodytext of a text element with ``<p>See <a href="t3://page?uid=2" target="_blank">About</a></p>``

    [
        {
            "_type": "block",
            "_key": "k1",
            "style": "normal",
            "markDefs": [
                {"_key": "k0", "_type": "link", "href": "https://example.org/about", "target": "_blank", "title": null}
            ],
            "children": [
                {"_type": "span", "_key": "k2", "marks": [], "text": "See "},
                {"_type": "span", "_key": "k3", "marks": ["k0"], "text": "About"}
            ]
        }
    ]

..  code-block:: json
    :caption: bodytext of a table element with a header row

    {
        "head": ["Name", "Age"],
        "body": [["Anna", "30"], ["Ben", "40"]],
        "foot": []
    }

..  _resources-links:

Links
-----

The link columns ``canonical_link`` (pages) and ``header_link`` (content) are
sent as an object with ``href``, ``target`` and ``title`` (schema
``HeadlessLink``), read from the typolink the editor set. ``target`` and
``title`` are ``null`` when the link doesn't set them; a column without a link
is ``null``.

``href`` is absolute: page links point to the page in the request language
(``/de/…`` for a German request), file links to the file's public URL, and
root-relative links get the request host. Only ``http``, ``https``, ``mailto``
and ``tel`` links are kept; any other link (a page that isn't available in the
language, an anchor, a record link) is ``null``.

..  code-block:: json
    :caption: header_link of ``t3://page?uid=2 _blank - "About us"`` in a German request

    {
        "href": "https://example.org/de/ueber-uns",
        "target": "_blank",
        "title": "About us"
    }

..  _resources-categories:

Categories
==========

Pages and content elements send their system categories in ``categories``,
in the order the editor gave them, each with its parent categories up to two
levels (``@type`` ``HeadlessCategory``):

..  code-block:: json
    :caption: categories of a content element in the category "Jazz" below "Music" below "Topics"

    [
        {
            "@type": "HeadlessCategory",
            "uid": 3,
            "title": "Jazz",
            "parent": {
                "@type": "HeadlessCategory",
                "uid": 2,
                "title": "Music",
                "parent": {"@type": "HeadlessCategory", "uid": 1, "title": "Topics", "parent": 4}
            }
        }
    ]

*   Only ``title`` and ``parent`` leave the backend, the notes in
    ``description`` and the categorized records of ``items`` don't. Categories
    have no endpoint of their own: ``headless_categories`` answers with
    ``405 Method Not Allowed``, so a client can't list the categories of the
    installation.
*   ``parent`` is ``null`` for a top-level category. Beyond the embed depth it
    is the ``uid`` of the parent, as in the example's ``4``.
*   Hidden and scheduled categories are left out, and so is a parent that the
    visitor may not see: its child then ends the hierarchy with
    ``"parent": null``.
*   Titles are in the request language. A translated record carries the
    categories of its default-language record, like Extbase reads it; a
    record of a language in free mode (``fallbackType: free``) carries its
    own. A category without translation is left out in a language without
    fallback.
*   Only the columns the resources list are sent: ``categories`` of
    ``headless_pages`` and of the content types (not of the fallback types).
    Other category columns, for example ``selected_categories`` of the
    categorized menus, are not sent.

A cached page expires when a category it may show starts or ends, and any edit
of a category flushes it, including a new translation.

A category column of a project content type or of an :ref:`own resource
<extension-points-resources>` embeds its categories the same way with
``'embed' => ['depth' => 3]``, or with fewer columns through ``embed.columns``.
