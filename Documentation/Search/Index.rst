..  _search:

==============================
Add search with indexed_search
==============================

..  code-block:: bash

    curl --get 'https://cms.example.org/_api/headless_search' \
        --data-urlencode 'q=bicycle -helmets' \
        --data-urlencode 'itemsPerPage=10'

..  code-block:: json

    {
        "query": "bicycle -helmets",
        "words": ["bicycle"],
        "totalItems": 1,
        "page": 1,
        "itemsPerPage": 10,
        "results": [{
            "uid": 42,
            "title": "Bicycles",
            "url": "https://www.example.org/products/bicycles",
            "excerpt": "Bicycles for city and gravel riding",
            "section": {"uid": 40, "title": "Products"}
        }]
    }

A static frontend can search without TYPO3 at runtime, see
:ref:`frontend-static-search`.

Set up and fill the index
=========================

#.  Install ``typo3/cms-indexed-search``.
#.  Set ``tca_api_headless.search.enabled: true`` in your site settings.
#.  Keep a TYPO3 frontend rendering of your pages with ``config.index_enable = 1``.
    Let a crawler or scheduled warm-up render every language and frontend
    user-group combination you need. API requests do not fill the index.

The TYPO3 rendering can stay unlinked from your headless frontend. Without
EXT:indexed_search, there is no search resource, regardless of the setting.

Choose request parameters
=========================

..  list-table:: GET /_api/headless_search
    :header-rows: 1
    :widths: 20 80

    *   - Parameter
        - Accepted values
    *   - ``q``
        - Required, non-empty, at most 200 characters. Only the first ten
          search words count; words need at least two characters.
    *   - ``page``
        - Positive integer, default ``1``. Pages beyond the last are empty.
    *   - ``itemsPerPage``
        - Integer from ``1`` to ``50``, default ``10``.
    *   - ``section``
        - Positive page uid of a first-level page below the site root.
          Searches that page and its descendants.

Words match parts of indexed words. Use ``"quoted phrases"`` for phrases,
``+`` for AND (the default), ``|`` for OR and ``-`` for NOT before a word.
URL-encode the query, especially ``+``. Other parameters are ignored.

..  list-table::
    :header-rows: 1
    :widths: 20 40 40

    *   - Status
        - Meaning
        - Your frontend action
    *   - 200
        - Results, possibly empty
        - Render and paginate with ``totalItems``.
    *   - 400 / invalid_request
        - Missing, empty or oversized query; invalid integer or bounds
        - Correct the query or pagination input.

Render the result
=================

``uid`` is the default-language page uid. ``title`` is the indexed title;
``url`` is absolute, uses ``frontendBase`` and keeps indexed static route
arguments, including record-detail routes. See :doc:`../Configuration/FrontendHost`.

``excerpt`` is plain text around the first matching word, or the indexed
description's start, up to 200 characters plus omission marks. Highlight it
and the title yourself with the lower-cased ``words``; excluded words are not
listed. ``section`` identifies the first-level ancestor, or is ``null`` for
the site root. Use its uid to filter results.

Ranking follows indexed_search: title, keywords and description matches rank
before body text, then frequency decides. ``totalItems`` counts deliverable
results before pagination. Responses send ``Cache-Control: private, no-store``;
search statistics are not written.

Access and languages
====================

*   Search is limited to the request site and language. indexed_search skips
    fallback-content renders, so those do not create an index for that language.
*   Results match the exact frontend user-group combination used when indexing.
    Render public pages for members too; index protected pages while logged in.
*   Delivery is checked again before pagination. Pages no longer available to
    the visitor or no longer of a delivered page type are omitted.

Only normal TYPO3 pages are searched, not documents, external URLs, indexing
configuration records or other ``typeNum`` renders. Extended plugin options
are fixed; mount point paths are not reproduced. See :doc:`../KnownProblems/Index`.
