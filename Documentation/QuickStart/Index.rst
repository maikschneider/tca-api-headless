..  _quick-start:

======================
Render your first page
======================

This tutorial connects an Astro page to TYPO3. You can use the same two
requests with another framework. Complete :doc:`../Installation/Index`
first, and add a text element to your site's root page.

1. Enable the site set
======================

..  code-block:: yaml
    :caption: config/sites/main/config.yaml

    dependencies:
      - maikschneider/tca-api-headless

Use your existing site identifier instead of ``main``. Keep its base,
languages and other configuration.

2. Name your content region
===========================

..  code-block:: yaml
    :caption: config/sites/main/settings.yaml

    tca_api_headless:
      regions:
        - '0:main'

The ``main`` region now contains elements from ``colPos`` 0. If your backend
layout gives that column an ``identifier``, the region takes that name
instead. A region without content is absent from the response. Add other
columns when you need them; :doc:`../Configuration/Regions` explains backend
layout identifiers and content type selection.

3. Resolve the frontend path
============================

..  code-block:: bash

    curl 'https://cms.example.org/_api/headless_pages?path=/'

..  code-block:: json

    {"hydra:totalItems": 1, "hydra:member": [{"uid": 1}]}

The example is shortened. The first member identifies the root page. For a
translated page, use that language's API base and a path relative to it,
for example ``/de/_api/headless_pages?path=/ueber-uns``.

4. Fetch and render the page
============================

..  code-block:: bash

    curl 'https://cms.example.org/_api/headless_pages/1'

..  code-block:: json

    {
        "uid": 1,
        "title": "Home",
        "regions": {
            "main": [{"uid": 10, "CType": "text", "header": "Welcome", "bodytext": []}]
        }
    }

Put your TYPO3 base URL in a server-side environment variable. This minimal
Astro page renders element headers:

..  code-block:: html
    :caption: src/pages/index.astro

    ---
    const base = import.meta.env.TYPO3_BASE_URL;
    const lookupUrl = new URL('_api/headless_pages', base);
    lookupUrl.searchParams.set('path', '/');
    const lookupResponse = await fetch(lookupUrl);
    if (!lookupResponse.ok) return new Response(null, {status: 503});
    const lookup = await lookupResponse.json();
    const match = lookup['hydra:member'][0];
    if (!match) return new Response(null, {status: 404});
    const pageResponse = await fetch(new URL(`_api/headless_pages/${match.uid}`, base));
    if (!pageResponse.ok) return new Response(null, {status: pageResponse.status});
    const page = await pageResponse.json();
    ---
    <h1>{page.title}</h1>
    <main>
      {(page.regions.main ?? []).map((element) => (
        'header' in element && element.header && <h2>{element.header}</h2>
      ))}
    </main>

Set ``TYPO3_BASE_URL=https://cms.example.org/`` with a trailing slash.
For static Astro builds, these requests run at build time; use server
rendering for per-request content. This first page omits routing, redirects,
SEO and rich text. Follow :doc:`../Frontend/Index` for the complete routing
flow and :doc:`../Endpoints/Content` for component mapping.

5. Generate your types
======================

..  code-block:: bash

    vendor/bin/typo3 tca-api:openapi main --output var/openapi.json

Export your site's OpenAPI document in the TYPO3 project. Generate the
frontend client from that file as described in :doc:`../Frontend/Contract`.
Use its content union to dispatch on ``CType`` and add components for the
content you enable. Never insert Portable Text JSON as raw HTML.

Next, configure :doc:`../Configuration/FrontendHost` if your frontend has a
different public URL, then use :doc:`../Deployment/Index` before going live.
