..  _start:

================
TCA API Headless
================

:Extension key:
   tca_api_headless

:Package name:
   maikschneider/tca-api-headless

:Version:
   |release|

:Language:
   en

:Author:
   Maik Schneider & Contributors

:License:
   This document is published under the
   `Open Publication License <https://www.opencontent.org/openpub/>`__.

:Rendered:
   |today|

----

TCA API Headless delivers editor-composed TYPO3 pages as JSON for headless
frontends. It is an add-on to `TCA API <https://github.com/maikschneider/tca-api>`__:
pages, content elements and navigation are TCA API resources, and TCA API's
OpenAPI document describes every response.

..  warning::

    The extension is in active development. Until 1.0.0 every minor version
    (0.x) may contain breaking changes to the API responses, the OpenAPI
    contract, site settings and PHP classes; the stability promise for the
    :ref:`extension points <extension-points>` starts with 1.0.0. Pin a minor
    version and read the changelog before updating.

----

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :class: pb-4
    :card-height: 100

    ..  card:: :ref:`Introduction <introduction>`

        What the extension delivers and how it builds on TCA API.

    ..  card:: :ref:`Installation <installation>`

        Composer and the site set.

    ..  card:: :ref:`Configuration <configuration>`

        Site settings.

    ..  card:: :ref:`Resources <resources>`

        The endpoints and their responses.

    ..  card:: :ref:`Contract <contract>`

        The OpenAPI document and generated client types.

    ..  card:: :ref:`Client integration <clients>`

        Routing, redirects, errors, sessions, caching, retries and static builds.

    ..  card:: :ref:`Forms <forms>`

        Forms of EXT:form: interactions, retries and limits.

    ..  card:: :ref:`Login <login>`

        Login, logout and password recovery of EXT:felogin.

    ..  card:: :ref:`Search <search>`

        Search results of EXT:indexed_search with frontend URLs.

    ..  card:: :ref:`Sitemap <sitemap>`

        XML and JSON sitemaps of pages and records with frontend URLs.

    ..  card:: :ref:`Editor preview <preview>`

        Hidden, scheduled and workspace content in the frontend; backend "View".

    ..  card:: :ref:`Deployment <deployment>`

        Reverse proxy, shared caches, clean-up, mail and rate limits in production.

    ..  card:: :ref:`Performance <performance>`

        Measured query, payload, latency and memory budgets.

    ..  card:: :ref:`Production use-case matrix <readiness>`

        Required scope, test and consumer evidence, outstanding acceptance gaps.

    ..  card:: :ref:`Extension points <extension-points>`

        Content types and resources of other extensions; stability policy.

    ..  card:: :ref:`Custom Extbase records <extbase-records>`

        The records of an Extbase extension as a resource: list, detail, filters, languages.

..  Table of Contents

..  toctree::
    :maxdepth: 2
    :titlesonly:
    :hidden:

    Introduction/Index
    Installation/Index
    Configuration/Index
    Resources/Index
    Contract/Index
    Clients/Index
    Forms/Index
    Login/Index
    Search/Index
    Sitemap/Index
    Preview/Index
    Deployment/Index
    Performance/Index
    Readiness/Index
    ExtensionPoints/Index
    ExtbaseRecords/Index
