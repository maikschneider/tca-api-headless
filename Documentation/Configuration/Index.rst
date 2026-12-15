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
        spacers: false
      contentTypes:
        - text
        - textmedia
        - textpic
        - image
        - header
        - bullets
        - table
        - uploads
        - html
        - shortcut
        - menu_abstract
        - menu_categorized_content
        - menu_categorized_pages
        - menu_pages
        - menu_recently_updated
        - menu_related_pages
        - menu_section
        - menu_section_pages
        - menu_sitemap
        - menu_sitemap_pages
        - menu_subpages
      fallbackCTypes: []
      cache:
        enabled: false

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

..  confval:: tca_api_headless.navigation.spacers
    :name: tca-api-headless-navigation-spacers
    :type: bool
    :default: false

    Lists menu separators (doktype 199) in navigation responses, as entries
    with ``url: null``, see :ref:`resources-navigation`. Without it, spacers
    and their subpages are left out like in a frontend menu without ``SPC``.

..  confval:: tca_api_headless.bootstrap.navigations
    :name: tca-api-headless-bootstrap-navigations
    :type: stringlist
    :default: []

    The navigations of the bootstrap, each as ``name:uid`` of the page it
    starts from, e.g. ``main:1`` and ``footer:42``, see
    :ref:`resources-bootstrap`. Names consist of letters, digits, ``-`` and
    ``_`` and are unique; any other entry makes the bootstrap fail.

..  confval:: tca_api_headless.bootstrap.settings
    :name: tca-api-headless-bootstrap-settings
    :type: stringlist
    :default: []

    The site settings the bootstrap delivers, by key, e.g.
    ``tca_api_headless.navigation.maxDepth``, see :ref:`resources-bootstrap`.
    The bootstrap is public: list no setting that holds a secret.

..  confval:: tca_api_headless.contentTypes
    :name: tca-api-headless-contenttypes
    :type: stringlist
    :default: ['text', 'textmedia', 'textpic', 'image', 'header', 'bullets', 'table', 'uploads', 'html', 'shortcut', 'menu_abstract', 'menu_categorized_content', 'menu_categorized_pages', 'menu_pages', 'menu_recently_updated', 'menu_related_pages', 'menu_section', 'menu_section_pages', 'menu_sitemap', 'menu_sitemap_pages', 'menu_subpages']

    Content types of the :ref:`catalog <resources-content>` that a page of
    this site delivers with their columns. The OpenAPI document of the site
    describes these types only. Content types a project adds to the catalog
    are delivered on the sites that list them, see
    :ref:`resources-content-project-types`. A type outside the catalog makes
    page requests and the OpenAPI document fail.

..  confval:: tca_api_headless.fallbackCTypes
    :name: tca-api-headless-fallbackctypes
    :type: stringlist
    :default: []

    Other content types that a page delivers with ``uid``, ``CType`` and
    ``header`` only (schema ``HeadlessContentFallbackRead``, its ``CType`` an
    enum of this list), also catalog types the site doesn't list in
    :confval:`tca-api-headless-contenttypes`. Entries listed there are
    ignored. Content elements of other types are left out. Every entry must be
    a ``CType`` defined in TCA.

..  confval:: tca_api_headless.frontendBase
    :name: tca-api-headless-frontendbase
    :type: string
    :default: ''

    Absolute URL of the frontend when it runs on another host than TYPO3,
    e.g. ``https://www.example.org/``. Page URLs use it instead of the site
    base and keep their path below it, so ``https://cms.example.org/de/about``
    becomes ``https://www.example.org/de/about``. This applies to ``url`` in
    navigation, breadcrumbs, languages and link and shortcut targets,
    ``meta.canonical``, ``meta.schema.url``, ``meta.alternates``, page links in
    link columns and Portable Text, and redirect targets on the site.
    The backend's :guilabel:`View` button opens pages there as well, see
    :ref:`preview`.
    Root-relative links an editor entered get the scheme and host of the
    frontend base. See :ref:`configuration-urls` for bases without scheme or
    host.

    File and image URLs stay on TYPO3, as do URLs outside the site base, e.g.
    of a language with a base on its own host. The path lookup still takes
    the path below the base of the request language. Empty: page URLs use the
    site base. A value that is not an absolute ``http(s)`` URL without query
    or fragment is logged as a warning and ignored.

..  confval:: tca_api_headless.images.widths
    :name: tca-api-headless-images-widths
    :type: stringlist
    :default: ['640', '1024', '1440', '1920']

    Widths in pixels of the ``srcset`` of :ref:`content images
    <resources-content-images>`. A crop variant gets the widths smaller than
    its fallback, plus the fallback's width. Values that are not positive
    integers are logged as a warning and ignored.

..  confval:: tca_api_headless.images.formats
    :name: tca-api-headless-images-formats
    :type: stringlist
    :default: ['webp']

    Formats of the ``sources`` of content images, in this order: ``webp``,
    ``avif``. A format the graphics backend (``GFX.processor``) can't write is
    left out, e.g. AVIF with GraphicsMagick. Other values are logged as a
    warning and ignored.

..  confval:: tca_api_headless.images.maxWidth
    :name: tca-api-headless-images-maxwidth
    :type: int
    :default: 2560

    The fallback of a content image is scaled down to this width at most; no
    ``srcset`` candidate is wider.

..  confval:: tca_api_headless.files.baseUrl
    :name: tca-api-headless-files-baseurl
    :type: string
    :default: ''

    Absolute URL of a CDN or proxy that serves the public directory of TYPO3
    (where ``fileadmin/`` and its ``_processed_/`` files are), e.g.
    ``https://cdn.example.org/``. The URLs of content images use it instead of
    the TYPO3 host: ``https://cms.example.org/fileadmin/a.jpg`` becomes
    ``https://cdn.example.org/fileadmin/a.jpg``. Never the frontend base.
    Empty: the TYPO3 host. An invalid value is logged as a warning and
    ignored, like ``frontendBase``.

Changed image settings apply to cached responses after a cache flush.

..  confval:: tca_api_headless.cache.enabled
    :name: tca-api-headless-cache-enabled
    :type: bool
    :default: false

    Stores the responses of this extension in TCA API's response cache, see
    :ref:`configuration-caching`.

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

..  confval:: tca_api_headless.forms.uploads.quarantineFolder
    :name: tca-api-headless-forms-uploads-quarantinefolder
    :type: string
    :default: ''

    The existing folder where uploaded files of forms wait until the form is
    submitted, as combined identifier, e.g. ``2:/forms/``. Its storage must
    not be public (``is_public`` off, outside the document root) and must be
    writable. A ``_recycler_`` folder in it or above it is not allowed: deleted
    files would stay there. Upload folders of fields must lie outside it.
    Without such a folder, forms with FileUpload or ImageUpload fields answer
    ``501``. See :ref:`forms-uploads`.

..  confval:: tca_api_headless.forms.uploads.maxFileSize
    :name: tca-api-headless-forms-uploads-maxfilesize
    :type: int
    :default: 10485760

    The largest file in bytes (10 MiB) a submission may upload, checked
    before anything is stored; a larger one answers ``413``
    ``upload_too_large``. The validators of the field and PHP's
    ``upload_max_filesize`` and ``post_max_size`` apply as well.

..  confval:: tca_api_headless.forms.uploads.maxFiles
    :name: tca-api-headless-forms-uploads-maxfiles
    :type: int
    :default: 10

    How many files one interaction may receive in total: every file sent
    counts, also replaced, removed and rejected ones, and concurrent
    submissions can't exceed it together; one more answers ``413``
    ``too_many_uploads``.

..  confval:: tca_api_headless.login.enabled
    :name: tca-api-headless-login-enabled
    :type: bool
    :default: false

    Serves login, logout and password recovery of EXT:felogin on the site,
    see :ref:`login`. Needs EXT:felogin (``typo3/cms-felogin``); the storage
    folder and the recovery mail come from felogin's site settings.

..  confval:: tca_api_headless.login.passwordResetPage
    :name: tca-api-headless-login-passwordresetpage
    :type: int
    :default: 0

    The frontend page where visitors set a new password. The recovery mail
    links to it in the request language with the parameter ``hash``. Without
    it, password recovery answers ``500``.

..  confval:: tca_api_headless.search.enabled
    :name: tca-api-headless-search-enabled
    :type: bool
    :default: false

    Serves search results of EXT:indexed_search on the site, see
    :ref:`search`. Needs EXT:indexed_search (``typo3/cms-indexed-search``)
    and an index filled by the TYPO3 frontend.

..  confval:: tca_api_headless.sitemap.itemsPerPage
    :name: tca-api-headless-sitemap-itemsperpage
    :type: int
    :default: 1000

    URLs per page of a sitemap, see :ref:`sitemap`. The sitemap index lists
    every page.

..  confval:: tca_api_headless.pageTitle.separator
    :name: tca-api-headless-pagetitle-separator
    :type: string
    :default: ': '

    Stands between the website title and the page title in the document title
    of a page (``meta.title.document``), as it is, spaces included, e.g.
    ``' | '``. Replaces ``config.pageTitleSeparator``, which TYPO3 reads from
    TypoScript and the API doesn't parse; unlike it, the value gets no space
    appended.

..  confval:: tca_api_headless.pageTitle.titleFirst
    :name: tca-api-headless-pagetitle-titlefirst
    :type: bool
    :default: false

    Puts the page title before the website title in the document title,
    like ``config.pageTitleFirst``.

..  _configuration-urls:

URLs
====

Every page, link and redirect URL in a response is absolute: navigation,
breadcrumbs, language versions, link and shortcut targets, ``meta`` (canonical,
schema.org URL, hreflang alternates), links in link columns and Portable Text,
redirect targets and form redirects. They are the URLs TYPO3 generates; whatever TYPO3 leaves
without scheme or host gets the ones of the API request, the way a browser
resolves it on the frontend. With :confval:`tca-api-headless-frontendbase`, a
URL below the site base then moves to the frontend base. Content image URLs
are absolute on the TYPO3 host or :confval:`tca-api-headless-files-baseurl`.
Other file URLs (``publicUrl``) come from TCA API's processors as configured
(``og_image`` and ``twitter_image`` are absolute) and are not covered by this
rule.

*   Base with scheme and host (``https://cms.example.org/``): URLs on it as
    they are.
*   Base without host (``/``): scheme, host and port of the request. A
    request to ``https://cms.example.org/_api/…`` gets
    ``https://cms.example.org/about``.
*   Base without scheme (``//cms.example.org/``): TYPO3 generates page URLs
    with ``https``, as for the frontend's canonical URL. Root-relative link and
    redirect targets an editor entered get the scheme of the request.

The TYPO3 frontend itself renders the canonical and hreflang URLs of a base
without host as root-relative paths, and the hreflang URLs of a base without
scheme as protocol-relative ones (``//cms.example.org/about``).

Behind a reverse proxy, the request is the one TYPO3 sees: configure
``reverseProxyIP`` and ``reverseProxySSL`` so it has the public scheme and
host, and restrict hosts with ``trustedHostsPattern``. URLs are only built for
HTTP requests; the CLI command ``tca-api:openapi`` writes none of them.

..  _configuration-caching:

Caching
=======

With :confval:`tca-api-headless-cache-enabled` set on a site, TCA API's
response cache stores its composed pages, path lookups and navigation trees
(default lifetime: one day). Sites without the setting are not cached.

*   The lookup is cached per ``path``, the navigation per ``depth``, the
    JSON sitemap per ``sitemap`` and ``page``, the
    :ref:`bootstrap <resources-bootstrap>` once per language; it is flushed
    and expires with the pages of its navigations.
*   Editing a record in the backend flushes every response it is part of:
    content elements created on, moved to or from, changed on or deleted from
    a page, edits of pages and their translations, new, moved or hidden
    pages, and edits of redirects. A lookup without a page also holds the
    :ref:`error page <resources-error-pages>`, and is flushed and expires
    with it.
*   A response expires when one of its records starts or ends, also a record
    that is not visible yet: content of the page and the content its
    shortcuts reference, the page, its translations and its rootline, the
    target and subpages of a shortcut page (on TYPO3 14 also the page a link
    page in its chain leads to), the pages of a navigation tree, and
    redirects. A page with a :ref:`menu <resources-menus>` that searches the
    site (recently updated, related pages or categorized content) expires
    when any page starts or ends, and a recently updated menu when one of its
    pages gets older than seven days.
*   Changes outside records, such as site configuration or backend layouts
    defined in records, need a cache flush. Editing the metadata of a file
    flushes the pages whose images or file links show it.
*   Only successful responses are stored. Forms (:ref:`forms`), the login
    resources (:ref:`login`), search (:ref:`search`) and XML sitemaps
    (:ref:`sitemap`) are never cached, nor are the responses of a site whose
    base has no host: their
    URLs depend on the host of the request (:ref:`configuration-urls`). After
    updating from 0.1.0, flush the response cache of such sites.
*   On TYPO3 13.4, a shortcut page to a random subpage keeps the target of the
    cached response until the entry is flushed or expires.
