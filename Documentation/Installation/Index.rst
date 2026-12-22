..  _installation:

=====================
Install the extension
=====================

Requirements
============

*   TYPO3 13.4 or 14.3, with EXT:seo.
*   PHP 8.2 or later, with DOM and Sodium; use a PHP version your TYPO3
    version supports.
*   `TCA API <https://github.com/maikschneider/tca-api>`__ 2.5.
*   An existing TYPO3 site with a root page and a configured base URL.

Install packages
================

..  code-block:: bash

    composer require "maikschneider/tca-api-headless:^0.8" "maikschneider/tca-api:^2.5"

This installs the current published headless release with released TCA API
2.5. The 1.0 documentation is being prepared; headless 1.0.0 is not yet a
tagged release. Keep a project lockfile for reproducible deployments.

Enable your site
================

..  code-block:: yaml
    :caption: config/sites/<identifier>/config.yaml

    dependencies:
      - maikschneider/tca-api-headless

Add **TCA API Headless** to every site that should deliver headless pages.
It includes TCA API's site set. Sites without it do not expose this
extension's resources.

..  code-block:: bash

    vendor/bin/typo3 extension:setup
    vendor/bin/typo3 cache:flush
    curl 'https://cms.example.org/_api/headless_pages?path=/'

Replace the URL with your site's base. The lookup returns a collection whose
first member identifies the root page. Continue with
:doc:`../QuickStart/Index` to fetch and render it.

If you use ``tca_api.allowedResources``, allow the resources you need.
Page delivery needs ``headless_pages`` and ``headless_content``; also allow
``headless_categories`` for embedded categories and ``headless_navigation``
for menus. Add bootstrap, sitemap and optional feature resources when using
them. They remain subject to the feature settings.

Optional features
=================

..  list-table::
    :header-rows: 1
    :widths: 35 65

    *   - Package
        - Enables
    *   - ``typo3/cms-form``
        - :doc:`Forms <../Forms/Index>` and their clean-up/health commands
    *   - ``typo3/cms-felogin`` (13.4.10 or later on TYPO3 13)
        - :doc:`Login, logout and password recovery <../Login/Index>`
    *   - ``typo3/cms-indexed-search``
        - :doc:`Search <../Search/Index>`
    *   - ``typo3/cms-redirects``
        - Redirect resolution in :doc:`path lookups <../Endpoints/Pages>`
    *   - ``b13/container``
        - Nested regions in :doc:`container content <../Endpoints/Content>`

Missing packages leave their endpoints out of OpenAPI and answer ``404``.
Forms, login and search also require an explicit site setting. Run cache
flush and extension setup after changing installed packages or TCA; flush
caches first when schema generation depends on changed TCA.

For proxy, mail and scheduled jobs, see :doc:`../Deployment/Index`.
