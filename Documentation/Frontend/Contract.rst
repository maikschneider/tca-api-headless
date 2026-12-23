..  _frontend-contract:

==================================
Generate types for your frontend
==================================

..  code-block:: bash

    curl https://cms.example.org/_api/openapi.json --output openapi.json
    vendor/bin/typo3 tca-api:openapi <site-identifier> --output openapi.json
    bun add @xima-media/tca-api-client
    bunx tca-api-client generate openapi.json src/api/schema.d.ts
    bunx tca-api-client compare openapi.json src/api/schema.d.ts

Use either HTTP or the CLI to obtain the site's OpenAPI document; they
describe the same contract. Unless ``tca_api.openApiExposed`` is
``DISABLED``, every answer of a headless resource links the document in its
``Link`` header (``rel="service-desc"``, see :ref:`deployment-crawlers`).
Install
`@xima-media/tca-api-client <https://www.npmjs.com/package/@xima-media/tca-api-client>`__
in your frontend, generate types with its CLI and use ``compare`` to detect
stale declarations.

Generate one file per site. The document includes only its enabled, allowed
resources and delivered content types, including project extensions. It is
served in every language. Regenerate after changing settings or extensions.
The headless extension version identifies its contract; OpenAPI
``info.version`` remains a TCA API setting.

Narrow content by CType
=======================

..  code-block:: typescript

    import { createApiClient } from '@xima-media/tca-api-client';
    import type { paths } from './api/schema';

    const api = createApiClient<paths>({ baseUrl: 'https://cms.example.org' });
    const { data: page } = await api.GET('/_api/headless_pages/{uid}', {
      baseUrl: 'https://cms.example.org/de',
      params: { path: { uid: 12 } },
    });
    for (const content of page!.regions.main ?? []) {
      if (content.CType === 'table') {
        const headings: string[] | undefined = content.bodytext?.head;
      }
    }

The schema is site-specific: this example requires ``headless_content`` and
``table`` in the site's catalog. If the site excludes ``headless_content``
from ``tca_api.allowedResources``, its pages have no ``regions`` in either
responses or types. A site without the headless set has no headless paths
or schemas.

..  list-table:: Main schemas
    :header-rows: 1
    :widths: 35 65

    *   -   Schema
        -   Shape
    *   -   ``HeadlessPagesRead``
        -   Page columns, ``breadcrumbs``, ``languages``, ``meta`` and, when
            content is enabled, ``regions``. See :doc:`../Endpoints/Pages`.
    *   -   ``HeadlessPagesCollection``, ``HeadlessPagesLookup``
        -   Path lookup with at most one member, route-specific ``title`` and
            optional ``plugins``, ``redirect`` or ``errorPage``.
    *   -   ``HeadlessPagesNotFound``, ``HeadlessPagesTarget``
        -   Page ``404`` with optional ``errorPage``; link/shortcut target
            with absolute ``url`` and ``uid`` (``null`` outside the site).
    *   -   ``HeadlessPagesBreadcrumb``, ``HeadlessPagesLanguage``, ``HeadlessPagesMeta``
        -   Trail entries; language availability and URLs; SEO metadata.
            ``HeadlessPagesTitle`` carries ``page`` and ``document`` titles.
    *   -   ``HeadlessContentRead``
        -   The site's per-CType schemas, discriminated by ``CType``.
            With no delivered types, it matches nothing.
    *   -   ``HeadlessContentFallbackRead``
        -   ``uid``, ``CType``, ``header``; only present when fallback types
            are configured. ``CType`` is their enum.
    *   -   ``PortableText``, ``HeadlessLink``, ``HeadlessImage``
        -   Rich text (narrow items by ``_type``), structured links and media.
            See :doc:`../Endpoints/Content`.
    *   -   ``HeadlessNavigationRead``, ``HeadlessBootstrapRead``
        -   Recursive navigation with state and ``hasSubpages``; shared site
            data. See :doc:`../Endpoints/Navigation`.
    *   -   ``HeadlessSessionSession``, ``HeadlessSessionLoginFailure``
        -   Session ``authenticated``, ``user`` or ``null`` and ``loginToken``;
            failed login. ``HeadlessSessionLogin`` is form-encoded.
            Recovery/reset schemas use the ``HeadlessPasswordRecovery`` and
            ``HeadlessPasswordReset`` prefixes. See :doc:`../Login/Index`.
    *   -   ``HeadlessSearchResults``, ``HeadlessSearchError``
        -   Search query, words, paging and results, or an error.
            See :doc:`../Search/Index`.

``headless_markdown`` answers ``text/markdown`` documented as a string; its
errors use ``HydraError``. See :doc:`../Endpoints/Markdown`. So does
``headless_llms``, see :doc:`../Endpoints/Llms`.

This document is the schema source, not a second hand-maintained frontend
model. TypeScript declarations describe values but do not validate JSON at
runtime; use the OpenAPI schemas if you also need runtime validation.
