..  _introduction:

============
Introduction
============

TCA API Headless turns your TYPO3 page tree into an API for a frontend of
your choice. Editors keep using pages, backend layouts, content elements and
translations. You map that content to components in your frontend.

What you get
============

..  list-table::
    :header-rows: 1
    :widths: 32 43 25

    *   - Resource
        - Delivers
        - Needs
    *   - ``headless_pages``
        - Pages by UID or path, regions and SEO
        - Core packages, EXT:seo
    *   - ``headless_content``
        - Typed content inside pages; no separate endpoint
        - Core packages
    *   - ``headless_categories``
        - Categories embedded in content and records
        - Core packages
    *   - ``headless_navigation``
        - Menus with current/active state
        - Core packages
    *   - ``headless_bootstrap``
        - Site, languages, selected settings and menus
        - Core packages
    *   - ``headless_sitemap``
        - XML for crawlers, JSON for static builds
        - EXT:seo
    *   - ``headless_markdown``
        - Pages as Markdown for agents and LLM crawlers
        - Core packages
    *   - ``headless_llms``
        - The site's llms.txt and llms-full.txt
        - EXT:seo
    *   - ``headless_forms``
        - Form fields, validation and submission
        - EXT:form
    *   - ``headless_session``
        - Frontend login and logout
        - EXT:felogin
    *   - ``headless_password_recovery``, ``headless_password_reset``
        - Password recovery and reset
        - EXT:felogin
    *   - ``headless_search``
        - Search results with frontend URLs
        - EXT:indexed_search

The API uses `TCA API <https://github.com/maikschneider/tca-api>`__ for resource
configuration, request handling, authentication, serialization and OpenAPI.
Generate types from your site's document rather than maintaining a second
schema in your frontend.

What stays in TYPO3
===================

Visibility, scheduled publishing, frontend groups, languages and fallbacks
follow TYPO3's frontend rules. The site set opts each site in; other sites do
not expose these resources.

The API does not render Fluid templates, plugins or a TypoScript JSON layer.
Configuration comes from site settings, TCA and PHP. Forms on TYPO3 13.4 are
the exception: that core needs frontend TypoScript to register form YAML.
See :doc:`../Forms/Index` and :doc:`../KnownProblems/Index` before planning
features that need native rendering.

Support and compatibility
=========================

Supported core lines are TYPO3 13.4 and 14.3. See :doc:`../Installation/Index`
for dependencies. From 1.0.0, responses, OpenAPI, documented settings and
:doc:`public extension points <../Extending/Index>` follow semantic versioning;
clients must tolerate additive properties. The :doc:`MCP server <../Mcp/Index>`
is experimental and excluded: its tools, their arguments and answers, and its
settings may change in any minor version. Report defects with versions,
minimal configuration and redacted output, never credentials, form state
handles or submitted personal data.
