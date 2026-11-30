..  _configuration:

=============
Configuration
=============

The site set defines these site settings. Change them in the backend module
:guilabel:`Site Management > Settings` or in the site's ``settings.yaml``.

..  code-block:: yaml
    :caption: config/sites/<identifier>/settings.yaml

    tca_api_headless:
      enabled: true
      regions:
        - '0:main'
        - '1:left'
        - '2:right'
        - '3:border'
      navigation:
        depth: 2
        maxDepth: 5
      fallbackCTypes: []

..  confval-menu::
    :name: site-settings
    :display: table
    :type:
    :default:

..  confval:: tca_api_headless.enabled
    :name: tca-api-headless-enabled
    :type: bool
    :default: true

    Serves the resources of this extension on the site. Set it to ``false`` to
    switch them off for a site that includes the set. A site without the set
    does not define the setting and does not serve them either.

..  confval:: tca_api_headless.regions
    :name: tca-api-headless-regions
    :type: stringlist
    :default: ['0:main', '1:left', '2:right', '3:border']

    Region names as ``colPos:region``, one entry per column. Pages without a
    backend layout use this map for all columns. Pages with a backend layout,
    their own or inherited through :guilabel:`Backend Layout (subpages of this
    page)`, use the ``identifier`` of the layout's columns and this map only
    for a column without one. Content in a column without a region name is
    left out. A malformed entry makes the page request fail.

..  confval:: tca_api_headless.navigation.depth
    :name: tca-api-headless-navigation-depth
    :type: int
    :default: 2

    Number of page levels below the requested page in a navigation response
    without a ``depth`` parameter. ``1`` lists only its subpages, ``0`` none.

..  confval:: tca_api_headless.navigation.maxDepth
    :name: tca-api-headless-navigation-maxdepth
    :type: int
    :default: 5

    Highest number of page levels a client can request with the ``depth``
    parameter of a navigation request. A higher ``depth`` is capped to it.

..  confval:: tca_api_headless.fallbackCTypes
    :name: tca-api-headless-fallbackctypes
    :type: stringlist
    :default: []

    Content types outside the built-in catalog that a page delivers with
    ``uid``, ``CType`` and ``header`` only (schema
    ``HeadlessContentFallbackRead``, its ``CType`` an enum of this list).
    Content elements of other types are left out. Every entry must be a
    ``CType`` defined in TCA.

..  confval:: tca_api_headless.frontendBase
    :name: tca-api-headless-frontendbase
    :type: string
    :default: ''

    Absolute URL of the frontend when it runs on another host than TYPO3,
    e.g. ``https://www.example.org/``. Page URLs use it instead of the site
    base and keep their path below it, so ``https://cms.example.org/de/about``
    becomes ``https://www.example.org/de/about``. This applies to ``url`` in
    navigation, breadcrumbs, languages and shortcut targets,
    ``meta.canonical``, ``meta.schema.url``, ``meta.alternates``, page links in
    link columns and Portable Text, and redirect targets on the site.
    Root-relative links an editor entered get the scheme and host of the
    frontend base.

    File and image URLs stay on TYPO3, as do URLs outside the site base, e.g.
    of a language with a base on its own host. The path lookup still takes
    the path below the base of the request language. Empty: page URLs use the
    site base. A value that is not an absolute ``http(s)`` URL without query
    or fragment is logged as a warning and ignored.

..  confval:: tca_api_headless.forms.enabled
    :name: tca-api-headless-forms-enabled
    :type: bool
    :default: false

    Serves the forms of EXT:form on the site, see :ref:`forms`. Needs
    EXT:form (``typo3/cms-form``) and its site set.

..  confval:: tca_api_headless.forms.allowedOrigins
    :name: tca-api-headless-forms-allowedorigins
    :type: stringlist
    :default: []

    Origins besides the site's own and the origin of ``frontendBase`` that may
    submit forms, e.g. ``https://www.example.org``. A browser on another
    origin also needs TCA API's CORS settings.

Caching
=======

TCA API's response cache is off for the resources of this extension.
