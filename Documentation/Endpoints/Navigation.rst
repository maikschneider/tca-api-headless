..  _endpoints-navigation:

===================================
Build menus and load site data once
===================================

..  code-block:: bash

    curl 'https://cms.example.org/_api/headless_navigation/1?depth=2&current=4'

..  code-block:: json

    {
        "uid": 1,
        "title": "Home",
        "nav_title": "",
        "url": "https://www.example.org/",
        "current": false,
        "active": true,
        "hasSubpages": true,
        "children": [
            {
                "uid": 4,
                "title": "About",
                "nav_title": "About us",
                "url": "https://www.example.org/about",
                "current": true,
                "active": true,
                "hasSubpages": false,
                "children": []
            }
        ]
    }

Each entry also sends ``slug`` and ``doktype``. Use ``nav_title`` when set,
otherwise ``title``. Children follow page-tree order, excluding pages hidden
in menus and other sites' trees. An omitted page removes its subtree too.

Control depth and state
=======================

``depth`` counts levels below the root. Without it, you get
``tca_api_headless.navigation.depth`` (default 2); a requested value above
``navigation.maxDepth`` (default 5) is capped. You can configure a default of
0 to return the root only, but query parameters must be positive integers.

``current`` is the visitor's page uid. It sets ``current`` on that page and
``active`` on it and its ancestors, including shortcuts to those pages.
Ancestors can be active even when the current page is hidden in menus or below
the requested depth. Inaccessible or wrong-site current pages are ignored.
Each requested current value has its own cache entry.

``hasSubpages`` tells you whether menu-visible subpages exist even beyond the
last level, where ``children`` is empty. Use it for lazy expansion.

..  list-table::
    :header-rows: 1

    *   -   Status
        -   Meaning
        -   Your frontend
    *   -   ``400``
        -   Invalid ``depth`` or ``current``.
        -   Send positive integers.
    *   -   ``404``
        -   Root unavailable, wrong-site or a spacer.
        -   Omit the menu or show your fallback navigation.

Link targets and spacers
========================

A link/shortcut entry has its own ``url`` plus ``target`` as described in
:doc:`Pages`. Link your menu to ``target.url``; a ``null`` target has no usable
destination. This is not an HTML target attribute: the page's Link target
field is not sent.

Set ``tca_api_headless.navigation.spacers: true`` to include spacers (doktype
199) and their children. They have ``url: null``, no ``target``, and are never
current; they can be active when the visitor is below them. You cannot request
a spacer as the root. Content menus never include them.

Load common site data
=====================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless:
      bootstrap:
        navigations:
          - 'main:1'
          - 'footer:42'
        settings:
          - 'tca_api_headless.navigation.maxDepth'

..  code-block:: bash

    curl 'https://cms.example.org/de/_api/headless_bootstrap'

The bootstrap accepts no parameters and returns four objects/sections:

*   ``site``: ``identifier``, ``rootPageId``, ``websiteTitle`` (language title,
    else site title, else ``null``) and ``frontendBase``.
*   ``languages``: enabled languages with ``languageId``, ``locale``,
    ``hreflang``, ``title``, ``navigationTitle``, frontend ``base`` and ``fallbacks``.
*   ``navigations``: your named roots, with the same shape as standalone
    requests without ``current``. Derive active state from page breadcrumbs.
*   ``settings``: explicitly listed keys, ``null`` when missing. Never expose
    secrets here.

An unavailable navigation is ``null``. All are ``null`` if the navigation
resource is disabled, excluded from ``tca_api.allowedResources`` or not public,
even for logged-in visitors. Otherwise trees reflect the request's groups;
bootstrap caching separates group contexts. Session information stays in
:doc:`/Login/Index`. See :doc:`/Configuration/Index` for both bootstrap settings.
