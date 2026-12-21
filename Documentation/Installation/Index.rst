..  _installation:

============
Installation
============

Requirements
============

*   TYPO3 13.4 or 14.3
*   PHP 8.2 or later
*   `TCA API <https://github.com/maikschneider/tca-api>`__ 2.5 or later
*   EXT:seo (``typo3/cms-seo``) for the SEO fields of pages

Composer
========

..  code-block:: bash

    composer require "maikschneider/tca-api-headless:^1.0"

The 1.0 constraint applies once the release is published. Before publication,
use the latest tagged release instead.

Site set
========

Add the site set **TCA API Headless** (``maikschneider/tca-api-headless``) to
every site that delivers headless pages. It depends on TCA API's site set, so
that one is included as well.

..  code-block:: yaml
    :caption: config/sites/<identifier>/config.yaml

    dependencies:
      - maikschneider/tca-api-headless

Sites without the set do not serve the resources of this extension. For a
production setup (reverse proxy, caches, clean-up, mail), see
:ref:`deployment`.

..  note::

    If a site restricts its resources with TCA API's ``tca_api.allowedResources``
    setting, add ``headless_pages``, ``headless_navigation`` and
    ``headless_content`` to the list.
