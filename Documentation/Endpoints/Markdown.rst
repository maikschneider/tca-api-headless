..  _endpoints-markdown:

=======================
Serve pages as Markdown
=======================

..  code-block:: bash

    curl 'https://cms.example.org/_api/headless_markdown/4'
    curl 'https://cms.example.org/de/_api/headless_markdown?path=/ueber-uns'

..  code-block:: markdown
    :caption: text/markdown; charset=utf-8

    # About

    > What the page is about

    ## Our team

    We build **bikes** in [Dresden](https://www.example.org/dresden).

    ![The workshop](https://cms.example.org/fileadmin/workshop.jpg)

``headless_markdown`` answers the page ``headless_pages`` delivers, written as
one Markdown document for agents, LLM crawlers and the site's
:doc:`llms.txt <Llms>`:
the same page by uid or by ``path``, in the request language, with the same
visibility, frontend groups, language availability and
:doc:`preview </Preview/Index>`. It never answers more than
``headless_pages``: a site that limits that resource to a role limits its
Markdown alike (``403``).

The document starts with the page title as ``#`` heading and its SEO
description, else its abstract, as block quote. Then follows the content of
every region in the order of the response, without region headings. Each
content element is written from its fields:

..  list-table::
    :header-rows: 1
    :widths: 30 70

    *   -   Field
        -   Markdown
    *   -   ``header``
        -   A heading at the level of ``header_layout`` (``0`` like ``2``,
            ``1`` as ``#``), linked with ``header_link``, followed by the
            ``subheader``. Hidden headers (``100``) are left out with their
            subheader.
    *   -   ``bodytext``
        -   Rich text with paragraphs, headings, block quotes, nested lists,
            code blocks, tables, bold, italic, code, strikethrough and links.
            Bullet lists as lists (definition lists as ``**term**:
            definition``), tables as GFM tables with their caption. Text of
            other types (``html``) without its markup.
    *   -   ``image``, ``assets``, ``media``
        -   Images as ``![alternative](url)``, other files and online media
            as ``[title](url)``, the file name without a title.
    *   -   ``records``, ``regions``
        -   Shortcut targets and container regions, recursively in their
            order.
    *   -   ``menu``
        -   A nested list of links: pages with their subpages, sections or
            abstract, or content elements.

Every other content type keeps its header. URLs are absolute. Text is escaped,
so it never turns into Markdown syntax. The output is CommonMark with GFM
tables and strikethrough.

..  list-table::
    :header-rows: 1

    *   -   Status
        -   Meaning
    *   -   ``400``
        -   ``path`` is missing.
    *   -   ``403``
        -   The request may not read ``headless_pages``, or a preview without
            a backend user or where ``headless_pages`` allows none.
    *   -   ``404``
        -   Unknown or hidden page, a page not served in the request language,
            a path without a page, with a redirect or with plugin route
            arguments (a record the page shows). Unlike ``headless_pages``,
            without the site's error page.

Errors are Hydra JSON-LD like every other resource. Markdown responses are
cached like the page where the site turns on
:ref:`the response cache <configuration-caching>`, as long as
``headless_pages`` is public. A shared cache at your frontend or CDN must
never keep responses marked ``no-store`` (to logged-in frontend users and
previews). Sites that narrow ``tca_api.allowedResources``
serve Markdown only when they list ``headless_markdown`` and
``headless_pages``, and its content only when they list ``headless_content``
too.
