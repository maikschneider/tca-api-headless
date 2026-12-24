..  _configuration-caching:

===================================
Enable and refresh response caching
===================================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless:
      cache:
        enabled: true

This enables TCA API's response cache for composed pages, path lookups,
navigation, bootstrap, Markdown pages and JSON sitemaps. The default lifetime
is one day, shortened by scheduled visibility changes.

Know what shares an entry
=========================

Entries are separated by site, language, frontend user groups and resource
operation, plus the relevant request parameters:

..  list-table::
    :header-rows: 1

    *   -   Response
        -   Additional variation
    *   -   Page
        -   Page uid and TCA API field selection.
    *   -   Path lookup
        -   ``path``.
    *   -   Navigation
        -   Root uid, ``depth`` and ``current``.
    *   -   Bootstrap
        -   Once per language and group context.
    *   -   Markdown page
        -   Page uid, or ``path``. Same refresh as the page.
    *   -   JSON sitemap
        -   ``sitemap`` and ``page``.

Know when it refreshes
======================

..  list-table::
    :header-rows: 1

    *   -   Change
        -   Refresh
    *   -   Backend edits of pages, translations, content, redirects or embedded records
        -   Flushes dependent responses, including content moved between pages.
    *   -   Start/end times
        -   Expires at the next relevant transition, including records not yet
            visible, ancestors, shortcut targets, referenced content and embeds.
    *   -   Menus searching the site
        -   Expires with relevant page transitions; recently updated menus also
            expire as pages leave their seven-day window.
    *   -   File metadata or collection edits
        -   Flushes dependent pages. On TYPO3 14.3, file changes also flush them
            with ``frontend.cache.autoTagging`` enabled.
    *   -   Site settings/configuration, backend layouts, files added to folder collections
        -   Flush manually; folder additions also appear after normal expiry.

Bootstrap entries follow their navigations' dependencies. Cached empty lookups
follow their composed error page. On TYPO3 13.4, a random-subpage shortcut keeps
the cached target until refresh.

Bypass and flush
================

Forms, login, search, llms.txt, preview, XML sitemaps and non-success
responses are not stored. Responses from host-less site bases bypass the cache
because their URLs use the request host. Markdown pages are stored only while
``headless_pages`` is public: a cache hit skips the check of its access roles.

..  code-block:: bash

    vendor/bin/typo3 cache:flush

You still need correct cache headers in your frontend and shared cache rules
in your proxy. Logged-in frontend user responses are ``private, no-store``;
see :doc:`/Frontend/Sessions` and :doc:`/Deployment/Index`.
