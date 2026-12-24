..  _mcp:

=====================================
Connect AI agents with the MCP server
=====================================

..  warning::

    The MCP server is experimental. Its tools, their arguments and answers,
    and its settings may change in any minor version.

The site serves read-only tools over the
`Model Context Protocol <https://modelcontextprotocol.io/>`__ (Streamable HTTP)
at ``/_mcp`` of every language, e.g. ``https://www.example.org/_mcp`` and
``https://www.example.org/de/_mcp``. An agent finds pages and reads them as
Markdown, with the visibility, language availability and response cache of the
API.

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless:
      mcp:
        enabled: true

Sites without the setting answer ``/_mcp`` like any unknown page. The server
needs no further package.

Tools
=====

..  list-table::
    :header-rows: 1

    *   -   Tool
        -   Arguments
        -   Answer
    *   -   ``get_page``
        -   ``path`` or ``uid``; ``format``: ``markdown`` (default) or ``json``
        -   The page from :doc:`../Endpoints/Markdown`, or its JSON from
            :doc:`../Endpoints/Pages`. A path with a redirect answers
            ``Redirect: <url>``.
    *   -   ``search``
        -   ``q``, ``page``, ``itemsPerPage`` (up to 50)
        -   :doc:`../Search/Index` results; needs the search setup.
    *   -   ``get_navigation``
        -   ``uid`` (the site root by default), ``depth``
        -   The tree of :doc:`../Endpoints/Navigation`.
    *   -   ``list_pages``
        -   ``page``
        -   The ``pages`` sitemap of :doc:`../Endpoints/Sitemaps`, each page
            with the ``path`` for ``get_page`` and its URL.

A tool the site doesn't serve (e.g. search without EXT:indexed_search) answers
a tool error with the API's status. Every answer is JSON, never a stream, and
no session is kept: clients of protocol versions 2025-03-26 to 2025-11-25
(``initialize`` handshake) and 2026-07-28 (stateless) are served on the same
endpoint.

Connect a client
================

..  code-block:: bash
    :caption: Claude Code

    claude mcp add --transport http example https://www.example.org/_mcp

..  code-block:: json
    :caption: Cursor, .cursor/mcp.json

    {
        "mcpServers": {
            "example": {"url": "https://www.example.org/_mcp"}
        }
    }

..  code-block:: bash
    :caption: MCP Inspector

    npx @modelcontextprotocol/inspector --cli https://www.example.org/_mcp \
        --transport http --method tools/list

The Inspector's browser UI calls from ``http://localhost:6274``: add that
origin to ``tca_api_headless.mcp.allowedOrigins`` on a development site.

Preview with an API key
=======================

Agents are anonymous: session cookies never reach the tools, and anonymous
answers never contain hidden, scheduled or workspace content. With
`EXT:api_key <https://extensions.typo3.org/extension/api_key>`__, an agent
previews ``get_page`` and ``get_navigation`` like the
:doc:`../Preview/Index` of an administrator:

..  code-block:: bash

    vendor/bin/typo3 apikey:create --title=agent --be-user=1 --site=main \
        --expires="+30 days" \
        --scope=headless_pages:read --scope=headless_pages:preview \
        --scope=headless_markdown:read --scope=headless_markdown:preview \
        --scope=headless_navigation:read --scope=headless_navigation:preview
    claude mcp add --transport http example https://www.example.org/_mcp \
        --header "Authorization: Bearer t3key_…"

The key is accepted over HTTPS only (``403`` otherwise). ``search`` and
``list_pages`` stay anonymous. Unpublished content then reaches the agent and
its model provider: bind such keys to a site, an expiry and, where possible,
``--allowed-ip``.

Web servers
===========

nginx and Apache with PHP-FPM serve the endpoint through TYPO3's front
controller without changes; it is tested on both with TYPO3 13.4 and 14.3.
Apache with PHP-FPM (``mod_proxy_fcgi``) hands the ``Authorization`` header
to PHP with the ``.htaccess`` TYPO3 ships. Hosts running PHP as CGI or
FastCGI (``mod_fcgid``, suEXEC) may drop it; ``CGIPassAuth On`` in the
``.htaccess`` passes it (Apache 2.4.13 or later). Answers are plain JSON, so
response buffering, compression and proxy timeouts need no settings. Behind a
TLS proxy, the key needs TYPO3 to see HTTPS (``reverseProxySSL``).

Security and limits
===================

*   Answers carry ``Cache-Control: no-store`` and
    ``X-Robots-Tag: noindex, nofollow``.
*   Requests with an ``Origin`` header outside ``allowedOrigins`` answer
    ``403``; hosts are checked by ``trustedHostsPattern``.
*   A request body is one JSON-RPC message of at most 64 KiB (``413``
    otherwise); ``q`` takes up to 200 characters, ``path`` up to 2000.
*   Each tool call is one or two API reads (a path lookup plus the page for
    ``get_page`` by path), so cached pages are cheap: turn on the
    :ref:`response cache <configuration-caching>`.
*   There is no rate limit: limit ``/_mcp`` at your reverse proxy, like the API.
