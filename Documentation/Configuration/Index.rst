..  _configuration:

==========================
Look up the site settings
==========================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless:
      enabled: true
      cache:
        enabled: true

Change these settings in :guilabel:`Site Management > Settings` or your site's
:file:`settings.yaml`. The ``maikschneider/tca-api-headless`` site set defines
them. TCA API's ``tca_api.allowedResources`` can restrict the resources further.

..  toctree::
    :maxdepth: 1

    Regions
    FrontendHost
    Caching

General
========

..  confval:: tca_api_headless.enabled
    :name: tca-api-headless-enabled
    :type: bool
    :default: true

    Serves the extension's resources on your site. Without the site set, the
    setting is undefined and the resources are not served.

..  confval:: tca_api_headless.frontendBase
    :name: tca-api-headless-frontendbase
    :type: string
    :default: ''

    Absolute HTTP(S) frontend base, without query or fragment. Moves page URLs
    below the site base and the backend View button there; empty keeps the site
    base. Invalid values are logged and ignored. See :doc:`FrontendHost`.

Content
========

..  confval:: tca_api_headless.regions
    :name: tca-api-headless-regions
    :type: stringlist
    :default: ['0:main', '1:left', '2:right', '3:border']

    Maps ``colPos:region`` where no backend layout column identifier applies.
    Unmapped columns are omitted; malformed entries fail page requests.
    See :doc:`Regions`.

..  confval:: tca_api_headless.contentTypes
    :name: tca-api-headless-contenttypes
    :type: stringlist
    :default: ['text', 'textmedia', 'textpic', 'image', 'header', 'bullets', 'table', 'uploads', 'html', 'shortcut', 'menu_abstract', 'menu_categorized_content', 'menu_categorized_pages', 'menu_pages', 'menu_recently_updated', 'menu_related_pages', 'menu_section', 'menu_section_pages', 'menu_sitemap', 'menu_sitemap_pages', 'menu_subpages']

    Catalog types your site sends with their columns. A type outside the catalog
    fails page requests and OpenAPI generation. See :doc:`Regions` and
    :doc:`/Extending/ContentTypes`.

..  confval:: tca_api_headless.fallbackCTypes
    :name: tca-api-headless-fallbackctypes
    :type: stringlist
    :default: []

    Other TCA-defined types sent only as ``uid``, ``CType`` and ``header``.
    Types also in ``contentTypes`` use their full schema; all unlisted types
    are omitted. See :doc:`Regions`.

Navigation
===========

..  confval:: tca_api_headless.navigation.depth
    :name: tca-api-headless-navigation-depth
    :type: int
    :default: 2

    Levels below the requested navigation root without a ``depth`` parameter:
    ``1`` means direct children, ``0`` none. See :doc:`/Endpoints/Navigation`.

..  confval:: tca_api_headless.navigation.maxDepth
    :name: tca-api-headless-navigation-maxdepth
    :type: int
    :default: 5

    Caps a client's requested ``depth``. It does not replace the default depth.

..  confval:: tca_api_headless.navigation.spacers
    :name: tca-api-headless-navigation-spacers
    :type: bool
    :default: false

    Includes spacers (doktype 199) and their subpages in navigation trees.
    Spacer entries have ``url: null``; content menus never list them.

Bootstrap
==========

..  confval:: tca_api_headless.bootstrap.navigations
    :name: tca-api-headless-bootstrap-navigations
    :type: stringlist
    :default: []

    Named navigation roots as ``name:uid``, for example ``main:1``.
    Names must be unique and contain only letters, digits, ``-`` or ``_``;
    invalid entries fail the bootstrap. See :doc:`/Endpoints/Navigation`.

..  confval:: tca_api_headless.bootstrap.settings
    :name: tca-api-headless-bootstrap-settings
    :type: stringlist
    :default: []

    Setting keys to expose in the bootstrap; missing settings become ``null``.
    Never list secrets: the bootstrap is public.

Images and files
=================

..  confval:: tca_api_headless.images.widths
    :name: tca-api-headless-images-widths
    :type: stringlist
    :default: ['640', '1024', '1440', '1920']

    Responsive image widths in pixels, up to each crop variant's fallback
    width, which is included too. Non-positive or non-integer values are logged
    and ignored. See :doc:`/Endpoints/Content`.

..  confval:: tca_api_headless.images.formats
    :name: tca-api-headless-images-formats
    :type: stringlist
    :default: ['webp']

    Source formats in order: ``webp`` and ``avif`` are supported. Formats your
    graphics backend cannot write are omitted; other values are logged and ignored.

..  confval:: tca_api_headless.images.maxWidth
    :name: tca-api-headless-images-maxwidth
    :type: int
    :default: 2560

    Maximum raster fallback width in pixels; no source candidate is wider.
    Invalid values use the default and log a warning.

..  confval:: tca_api_headless.files.baseUrl
    :name: tca-api-headless-files-baseurl
    :type: string
    :default: ''

    Absolute HTTP(S) CDN/proxy base serving TYPO3's public directory, without
    query or fragment. Content image URLs use it instead of the TYPO3 host;
    empty keeps that host. Invalid values are logged and ignored.
    See :doc:`FrontendHost`.

Cache
=====

..  confval:: tca_api_headless.cache.enabled
    :name: tca-api-headless-cache-enabled
    :type: bool
    :default: false

    Enables TCA API's response cache for cacheable headless resources on your
    site. See :doc:`Caching` for refresh and bypass rules.

Forms
=====

..  confval:: tca_api_headless.forms.enabled
    :name: tca-api-headless-forms-enabled
    :type: bool
    :default: false

    Enables EXT:form delivery. You need ``typo3/cms-form`` and its site set;
    see :doc:`/Forms/Index`.

..  confval:: tca_api_headless.forms.allowedOrigins
    :name: tca-api-headless-forms-allowedorigins
    :type: stringlist
    :default: []

    Additional origins allowed to submit forms, besides the site's and
    ``frontendBase``'s origins. Cross-origin browsers also need TCA API CORS
    configuration; see :doc:`/Forms/Index`.

..  confval:: tca_api_headless.forms.uploads.quarantineFolder
    :name: tca-api-headless-forms-uploads-quarantinefolder
    :type: string
    :default: ''

    Existing writable folder as a combined identifier, for example ``2:/forms/``.
    Use a non-public storage outside the document root, no ``_recycler_``
    ancestor, and final upload folders outside quarantine. Without it, upload
    forms answer ``501``. See :doc:`/Forms/Index`.

..  confval:: tca_api_headless.forms.uploads.maxFileSize
    :name: tca-api-headless-forms-uploads-maxfilesize
    :type: int
    :default: 10485760

    Maximum bytes per uploaded file; exceeding it answers ``413 upload_too_large``.
    Field validators and PHP's ``upload_max_filesize``/``post_max_size`` also apply.

..  confval:: tca_api_headless.forms.uploads.maxFiles
    :name: tca-api-headless-forms-uploads-maxfiles
    :type: int
    :default: 10

    Maximum files received per interaction, including replaced, removed and
    rejected files across concurrent submissions. Exceeding it answers
    ``413 too_many_uploads``.

Login
=====

..  confval:: tca_api_headless.login.enabled
    :name: tca-api-headless-login-enabled
    :type: bool
    :default: false

    Enables login, logout and password recovery. You need ``typo3/cms-felogin``;
    its settings supply storage pages and recovery mail. See :doc:`/Login/Index`.

..  confval:: tca_api_headless.login.passwordResetPage
    :name: tca-api-headless-login-passwordresetpage
    :type: int
    :default: 0

    Frontend reset page linked in recovery mail, in the request language with
    ``hash``. Without it, recovery answers ``500``.

Search
======

..  confval:: tca_api_headless.search.enabled
    :name: tca-api-headless-search-enabled
    :type: bool
    :default: false

    Enables results from ``typo3/cms-indexed-search``. You must fill the index
    through TYPO3 frontend rendering; see :doc:`/Search/Index`.

MCP server
==========

..  confval:: tca_api_headless.mcp.enabled
    :name: tca-api-headless-mcp-enabled
    :type: bool
    :default: false

    Serves read-only tools for AI agents at ``/_mcp`` of every language of the
    site. Experimental; see :doc:`/Mcp/Index`.

..  confval:: tca_api_headless.mcp.allowedOrigins
    :name: tca-api-headless-mcp-allowedorigins
    :type: stringlist
    :default: []

    Origins of browser-based MCP clients, e.g. ``http://localhost:6274`` for
    the MCP Inspector. Requests with another ``Origin`` header answer ``403``;
    clients outside a browser send none.

Sitemap
========

..  confval:: tca_api_headless.sitemap.itemsPerPage
    :name: tca-api-headless-sitemap-itemsperpage
    :type: int
    :default: 1000

    URLs per sitemap page; values below ``1`` use ``1``. The index lists all
    pages. See :doc:`/Endpoints/Sitemaps`.

Page title
===========

..  confval:: tca_api_headless.pageTitle.separator
    :name: tca-api-headless-pagetitle-separator
    :type: string
    :default: ': '

    Literal separator, spaces included, between website and page title in
    ``meta.title.document``. Replaces TypoScript's ``config.pageTitleSeparator``
    without adding a space. See :doc:`/Endpoints/Pages`.

..  confval:: tca_api_headless.pageTitle.titleFirst
    :name: tca-api-headless-pagetitle-titlefirst
    :type: bool
    :default: false

    Puts the page title before the website title, like ``config.pageTitleFirst``.
