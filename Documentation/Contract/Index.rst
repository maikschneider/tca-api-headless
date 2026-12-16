..  _contract:

========
Contract
========

The OpenAPI document of the site is the contract of the extension: TCA API
writes it, and the extension types everything it adds to the responses.
Clients generate their types from it and validate against it; there is no
second schema.

..  code-block:: bash

    # Served by the site, in every language
    curl https://example.org/_api/openapi.json

    # Written by the CLI, equal to the served document
    vendor/bin/typo3 tca-api:openapi <site identifier> --output openapi.json

The document belongs to the site: a site without the site set has none of the
extension's paths and schemas, and the content types and fallback content types
of the site are part of it. Regenerate client types when site settings or the
extension change. The extension's version is the contract version; OpenAPI's
``info.version`` stays a setting of TCA API.

Shapes
======

..  list-table::
    :header-rows: 1
    :widths: 30 70

    *   -   Schema
        -   Shape
    *   -   ``HeadlessPagesRead``
        -   A page (``GET /_api/headless_pages/{uid}``): its columns plus the
            required ``breadcrumbs``, ``languages``, ``meta`` and ``regions``.
    *   -   ``HeadlessPagesBreadcrumb``
        -   One page of the trail: ``uid``, ``title``, ``nav_title``, ``url``
            (absolute) and ``doktype``, see :ref:`resources-breadcrumbs`.
    *   -   ``HeadlessPagesLanguage``
        -   The page in one site language: ``languageId``, ``locale``,
            ``hreflang``, ``title``, ``url`` (absolute or ``null``),
            ``available`` and ``active``, see :ref:`resources-languages`.
    *   -   ``HeadlessPagesMeta``
        -   ``title`` (``HeadlessPagesTitle``: ``page``, ``document``),
            ``robots`` (enum), ``canonical`` (absolute URL or ``null``),
            ``schema`` (schema.org ``WebPage``) and ``alternates`` (hreflang),
            see :ref:`resources`.
    *   -   ``regions``
        -   An object of region names, each an array of content elements:
            ``HeadlessContentRead``, or ``HeadlessContentFallbackRead`` when the
            site allows fallback types.
    *   -   ``HeadlessContentRead``
        -   One schema per content type of the site's
            :confval:`tca-api-headless-contenttypes` (``HeadlessContentTextRead``
            …), discriminated by ``CType``. Schemas of other types are left out;
            without any type, ``HeadlessContentRead`` matches nothing.
    *   -   ``HeadlessContentFallbackRead``
        -   ``uid``, ``CType`` and ``header``. ``CType`` is an enum of the
            site's :confval:`tca-api-headless-fallbackctypes`; without any, the
            schema is missing.
    *   -   ``bodytext``
        -   ``PortableText`` (``text``, ``textmedia``; its items are
            ``PortableTextBlock``, ``PortableTextCode`` or
            ``PortableTextTable``, discriminated by ``_type``),
            ``HeadlessBulletList``
            (``bullets``) or ``HeadlessTable`` (``table``), see
            :ref:`resources-bodytext`.
    *   -   ``HeadlessLink``
        -   ``canonical_link`` and ``header_link``: ``href``, ``target`` and
            ``title``, or ``null``. Link annotations (``PortableTextLink``)
            carry the same properties, see :ref:`resources-links`.
    *   -   ``menu``
        -   The items of a menu content element: ``HeadlessMenuPage``,
            ``HeadlessMenuAbstractPage``, ``HeadlessMenuSitemapPage``,
            ``HeadlessMenuSectionPage`` (with ``HeadlessMenuSection``) or
            ``HeadlessMenuContent`` by ``CType``; link pages and shortcuts have
            ``target`` (``HeadlessMenuTarget``), see :ref:`resources-menus`.
    *   -   ``HeadlessPagesCollection``
        -   The path lookup (``GET /_api/headless_pages?path=``): ``path`` is a
            required query parameter, ``hydra:member`` holds at most one
            ``HeadlessPagesLookup`` (``@type``, ``@id``, ``uid``, ``title``
            of the URL (``HeadlessPagesTitle``), and
            ``plugins`` with the route arguments of domain plugins, see
            :ref:`extension-points-domain-plugins`). With
            EXT:redirects it may carry ``redirect``
            (``HeadlessPagesRedirect``: ``url``, ``statusCode``) instead, see
            :ref:`resources-redirects`. An empty collection may carry the
            site's ``errorPage`` (``HeadlessPagesRead``).
    *   -   ``HeadlessPagesNotFound``
        -   The ``404`` of ``GET /_api/headless_pages/{uid}``: ``HydraError``
            with the site's ``errorPage`` (``HeadlessPagesRead``) when it
            configures one, see :ref:`resources-error-pages`.
    *   -   ``HeadlessPagesTarget``
        -   ``target`` of link pages and shortcuts: ``uid`` (``null`` for a URL
            outside the site) and absolute ``url``, or ``null``. Other pages
            have no ``target``, see :ref:`resources-shortcut-pages`.
    *   -   ``HeadlessNavigationRead``
        -   A navigation entry with required ``uid``, ``url`` (absolute,
            ``null`` for a spacer), ``current``, ``active`` (booleans, see the
            ``current`` parameter), ``hasSubpages`` (boolean) and
            ``children``, which are navigation entries themselves. Link
            pages and shortcuts have ``target`` (``HeadlessNavigationTarget``).
    *   -   ``HeadlessSessionSession``
        -   The frontend user session: ``authenticated``, ``user`` (``uid``,
            ``username``, ``name``) or ``null``, ``loginToken``; a failed login
            answers ``HeadlessSessionLoginFailure``. The login and logout fields
            are ``HeadlessSessionLogin`` (form-encoded), see :ref:`login`.
    *   -   ``HeadlessPasswordRecovery…``, ``HeadlessPasswordReset…``
        -   The requests and answers of password recovery, each with a constant
            ``status`` or ``error``, see :ref:`login`.
    *   -   ``HeadlessSearchResults``
        -   The answer of ``GET /_api/headless_search`` with the closed
            parameters ``q``, ``page``, ``itemsPerPage`` and ``section``:
            ``query``, ``words``, ``totalItems``, ``page``, ``itemsPerPage``
            and ``results`` (``HeadlessSearchResult``: ``uid``, ``title``,
            absolute ``url``, ``excerpt``, ``section`` or ``null``); errors
            are ``HeadlessSearchError``, see :ref:`search`.

The extension only extends what the site's document contains. If a site
narrows ``tca_api.allowedResources``, the shapes of the missing resources are
left out, and pages of a site without ``headless_content`` have no
``regions``, neither in the document nor in the response.

Resources of other extensions on a headless site, like the records of
:ref:`extbase-records`, are part of the same document, including the columns
this extension's processors send and the ``plugins`` of their domain plugins.

Generated types
===============

`@xima-media/tca-api-client <https://www.npmjs.com/package/@xima-media/tca-api-client>`__
generates TypeScript types from the document and checks them in CI. Content
elements narrow on ``CType``:

..  code-block:: bash

    bunx tca-api-client generate openapi.json src/api/schema.d.ts
    bunx tca-api-client compare openapi.json src/api/schema.d.ts

..  code-block:: typescript

    import { createApiClient, hydraItems } from '@xima-media/tca-api-client';
    import type { paths } from './api/schema';

    const api = createApiClient<paths>({ baseUrl: 'https://example.org' });
    const baseUrl = 'https://example.org/de';

    const { data: lookup } = await api.GET('/_api/headless_pages', { baseUrl, params: { query: { path: '/ueber-uns' } } });
    const uid = hydraItems(lookup)[0]?.uid;
    const { data: page } = await api.GET('/_api/headless_pages/{uid}', { baseUrl, params: { path: { uid: uid! } } });

    for (const content of page!.regions.main ?? []) {
        if (content.CType === 'table') {
            content.bodytext?.head; // string[]
        }
    }

The repository's ``demo/`` directory holds an Astro site rendered on the server
that uses the client this way, including login-protected pages; the
:ref:`client integration <clients>` describes its request flows.

Contract checks
===============

CI checks the contract on TYPO3 13.4 and 14.3 for every fixture site of the
repository, each a profile of the settings: the built-in content types with
fallback types, project content types, b13/container types, a site without
fallback types, sites without the page or the content resource, and sites
without the site set.

*   Every site serves the document of the CLI in every language, anonymously,
    to a logged-in frontend user and in a preview.
*   Every body of the HTTP tests, including error answers, previews, forms and
    nested content, matches the document of its site and type-checks against
    the client generated from that document.
*   No generated client narrows on a discriminator value that no body carries.
    openapi-typescript names a member of a discriminated union that the mapping
    leaves out by its schema name.
*   The types of the demo and the website equal the ones generated from their
    sites' documents.

Login-protected pages
=====================

Responses depend on the frontend user of the request. Send the visitor's
session cookie to the TYPO3 site with each request, and only there. A
server-rendered frontend forwards the cookie per request; it must not
prerender such pages or let shared caches store them. Every API response to a
logged-in frontend user carries ``Cache-Control: private, no-store``, see
:ref:`deployment` and :ref:`clients`.
