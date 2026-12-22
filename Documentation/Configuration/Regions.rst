..  _configuration-regions:

====================================
Map columns and choose content types
====================================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless:
      regions:
        - '0:main'
        - '1:sidebar'
      contentTypes:
        - header
        - text
        - image
        - shortcut
      fallbackCTypes:
        - div

Your page's ``regions`` maps names to content elements in backend order;
``colPos`` is not sent. A page without content has an empty object.

Name backend layout columns
===========================

..  code-block:: typoscript
    :caption: A column inside your backend layout's rows

    columns {
      1 {
        name = Main content
        colPos = 0
        identifier = main
      }
      2 {
        name = Sidebar
        colPos = 1
        identifier = sidebar
      }
    }

A page uses its own backend layout, or the nearest inherited
:guilabel:`Backend Layout (subpages of this page)`. Each column's ``identifier``
is its region name; without one, the ``regions`` setting supplies the name.
Without a backend layout, the setting maps all columns. Content in unmapped
columns is omitted. Flush the response cache after changing layouts.

Choose full or fallback content
===============================

``contentTypes`` selects types from the shared ``headless_content`` catalog.
You get their declared, type-specific columns and a schema per type in your
site's OpenAPI document. An unknown catalog type fails page requests and
OpenAPI generation. See :doc:`/Endpoints/Content` for built-in types and
:doc:`/Extending/ContentTypes` to add your own.

``fallbackCTypes`` allows other TCA-defined types as ``{uid, CType, header}``
only, without nested content. A type in both settings uses its full schema.
All other types are omitted.

In ``strict``/``fallback`` languages, connected content keeps the default
record's uid. In ``free`` mode, content has its own uid and sorting; when the
page falls back to the default language, its content does too.

Use or add page properties
==========================

..  code-block:: php
    :caption: EXT:site_package/Configuration/TcaApi/Overrides/HeadlessPages.php

    $GLOBALS['TCA_API']['headless_pages']['columns']['author'] = [
        'groups' => ['show'],
    ];

Besides SEO and composed fields, pages send ``title``, ``nav_title``,
``subtitle``, ``abstract``, ``lastUpdated``, ``layout``, ``backend_layout``,
``media``, ``slug`` and ``categories``. ``abstract`` may be ``null``;
``lastUpdated`` is an ISO 8601 date or ``null``. ``backend_layout`` is the
effective frontend layout identifier, including provider prefixes such as
``pagets__twoColumns``, or ``none``/``default``.

Every extra field is explicit. Your override applies to every site serving
``headless_pages``; TCA API derives its OpenAPI type. Page ``media`` uses the
responsive image format described in :doc:`/Endpoints/Content`.
