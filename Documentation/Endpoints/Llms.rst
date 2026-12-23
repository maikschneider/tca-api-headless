..  _endpoints-llms:

=================
Serve an llms.txt
=================

..  code-block:: bash

    curl 'https://cms.example.org/_api/headless_llms'
    curl 'https://cms.example.org/de/_api/headless_llms?full=1'

..  code-block:: markdown
    :caption: text/markdown; charset=utf-8

    # Bike workshop

    > Bikes built in Dresden

    ## Pages

    - [Home](https://www.example.org/)
    - [About](https://www.example.org/about): Who we are

    ## API

    - [OpenAPI document](https://cms.example.org/_api/openapi.json): the contract of every resource of this API
    - [Pages sitemap](https://cms.example.org/_api/headless_sitemap?sitemap=pages): the URLs of these pages as JSON
    - [Full text](https://cms.example.org/_api/headless_llms?full=1): this list with the Markdown of every page

``headless_llms`` answers the `llms.txt <https://llmstxt.org/>`__ of the
request site in the request language, so a frontend serves it at
``/llms.txt`` by passing the request on, without a page selection of its own:

*   The heading is the website title of the language, else of the site, else
    the title of the root page in the language, else the base URL of the
    language. The root page's SEO description, else its abstract, follows as
    block quote.
*   ``## Pages`` lists exactly the pages of the ``pages`` sitemap (see
    :doc:`Sitemaps`), in its order: the same visibility, frontend groups,
    language availability and page types, no no-index pages and no pages of
    other sites. Each entry links the title to the frontend URL, followed by
    the SEO description, else the abstract.
*   ``## API`` links the OpenAPI document (where ``tca_api.openApiExposed``
    lets the request read it) and, where the site serves them, the pages
    sitemap, the full text (only when the request may read it) and
    :doc:`search </Search/Index>`, on the host of the request.

Where the site serves ``headless_llms``, every answer of a headless resource
links the llms.txt below the API prefix of the request in its ``Link`` header
(``rel="describedby"``, see :ref:`deployment-crawlers`), so an agent that
reads one answer finds it.

With ``full=1``, the answer is the llms-full.txt: every page of the list
follows as ``### [Title](URL)`` with its Markdown, exactly as
:doc:`headless_markdown <Markdown>` writes it. The full text never answers
more than ``headless_markdown`` and ``headless_pages``: a site that doesn't
serve them answers ``404``, a request that may not read them ``403``. It
composes every page in one request, so cache it at your frontend or CDN if
your site has many pages.

..  list-table::
    :header-rows: 1

    *   -   Status
        -   Meaning
    *   -   ``400``
        -   ``full`` is not ``1``.
    *   -   ``403``
        -   With ``full=1``: the request may not read ``headless_markdown``
            or ``headless_pages``.
    *   -   ``404``
        -   With ``full=1``: the site doesn't serve ``headless_markdown`` or
            ``headless_pages``.

Errors are Hydra JSON-LD like every other resource. Neither answer is cached:
the response cache keeps JSON only. Sites that narrow
``tca_api.allowedResources`` serve the llms.txt only when they list
``headless_llms``.

..  code-block:: typescript
    :caption: Astro: src/pages/llms.txt.ts (one language)

    import type { APIRoute } from 'astro';

    export const prerender = false;
    const api = 'https://cms.example.org/_api/headless_llms';

    export const GET: APIRoute = async () => {
      const response = await fetch(api);
      return new Response(await response.text(), {
        status: response.status,
        headers: { 'Content-Type': response.headers.get('Content-Type') ?? 'text/markdown' },
      });
    };

Add ``llms-full.txt`` the same way with ``?full=1``.
