..  _configuration-frontend-host:

=====================================
Run the frontend on another host
=====================================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless:
      frontendBase: 'https://www.example.org/'
      files:
        baseUrl: 'https://cdn.example.org/'

With TYPO3 at ``https://cms.example.org/``, page URLs such as
``https://cms.example.org/de/about`` become
``https://www.example.org/de/about``. Your API requests still go to TYPO3.

Move page URLs, not API requests
================================

``frontendBase`` replaces the site base while keeping the path below it. This
covers navigation, breadcrumbs, languages, page links in columns and Portable
Text, link/shortcut targets, canonical/schema/hreflang URLs, and local redirect
targets. Root-relative editorial links use its scheme and host.

URLs outside the site base stay unchanged, including a language on its own
host. The path lookup still takes the path below the request language's base:
``/de/about`` becomes ``/de/_api/headless_pages?path=/about``.

Leave ``frontendBase`` empty to keep the site base. Use an absolute HTTP(S)
URL without query or fragment; invalid values are logged and ignored.

Serve images from a CDN
=======================

``files.baseUrl`` must serve TYPO3's public directory, including ``fileadmin/``
and ``_processed_/``. It moves responsive content image URLs to that base,
not to ``frontendBase``. Empty keeps the TYPO3 host; invalid URLs are logged
and ignored. Flush cached responses after changing image settings.

This rule does not cover every TCA API file processor's ``publicUrl``.
In particular, file links use their processor configuration; the SEO image
fields are absolute on TYPO3.

Resolve bases without a scheme or host
======================================

Every page, link and redirect URL in a response is absolute:

..  list-table::
    :header-rows: 1

    *   -   Site base
        -   Result without ``frontendBase``
    *   -   ``https://cms.example.org/``
        -   Keeps its scheme and host.
    *   -   ``/``
        -   Uses the API request's scheme, host and port.
    *   -   ``//cms.example.org/``
        -   TYPO3 generates page URLs with HTTPS. Root-relative editorial link
            and redirect targets use the request scheme.

Host-less site bases bypass the response cache because URLs depend on the
request host. Configure proxy trust and public host/scheme correctly; see
:doc:`/Deployment/Index`.

Open the frontend from the backend
==================================

The backend :guilabel:`View` button opens the page on ``frontendBase``, including
query parameters and workspace pages. Your frontend must forward the backend
session cookie and send the preview header to show unpublished content;
see :doc:`/Preview/Index`. Moving the URL alone does not grant preview access.
