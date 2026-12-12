..  _search:

======
Search
======

Visitors search the pages of a site through the API. The index is the one of
EXT:indexed_search, and the search is the one of its plugin: the same words,
operators, ranking and access rules. The API returns the results with their
frontend URLs; it adds no index of its own.

Setup
=====

#.  Require EXT:indexed_search: ``composer require typo3/cms-indexed-search``.
    TYPO3 13.4 and 14.3 are supported.
#.  Set :confval:`tca_api_headless.search.enabled <tca-api-headless-search-enabled>`
    to ``true``.
#.  Fill the index. indexed_search indexes a page while TYPO3 renders it in
    the frontend with ``config.index_enable = 1``, in every language and for
    every combination of frontend user groups it is rendered with. A headless
    site keeps a TYPO3 frontend for that (it may stay unlinked), and a crawler
    or a scheduled warm-up renders its pages. The API reads no TypoScript.

Without EXT:indexed_search the site has no search resource, whatever the
setting says.

Searching
=========

``GET /_api/headless_search?q=<words>``
    Searches the pages of the request site in the request language. The
    parameters are closed; anything else is ignored.

    ``q`` (required)
        Up to 200 characters. Words of at least two characters, as in the
        plugin: a word matches as part of an indexed word, ``"quoted
        phrases"`` match as written, and ``+`` (and, the default), ``|`` (or)
        and ``-`` (not) before a word combine them. Only the first ten words
        count.

    ``page``, ``itemsPerPage``
        A page of the results: ``page`` from 1, ``itemsPerPage`` from 1 to
        50 (default 10). A page after the last one is empty.

    ``section``
        uid of a page on the first level below the site root: only results on
        or below it.

    A missing or empty query, a longer one, and a value that is no positive
    integer or out of bounds answer ``400`` (``{"error": "invalid_request"}``).

The answer:

..  code-block:: json

    {
        "query": "bicycle -helmets",
        "words": ["bicycle"],
        "totalItems": 1,
        "page": 1,
        "itemsPerPage": 10,
        "results": [
            {
                "uid": 8101,
                "title": "Bicycles",
                "url": "https://www.example.com/products/bicycles",
                "excerpt": "Bicycles Our bicycle range for city and gravel riding",
                "section": { "uid": 8100, "title": "Products" }
            }
        ]
    }

``words``
    The search words in the results, lower-cased, to highlight them in
    ``title`` and ``excerpt``; excluded words are not listed.

``totalItems``
    The exact number of results the visitor may see.

``results``
    Ranked like the plugin: by where the words appear (title, keywords and
    description before the text), then by how often.

    ``uid``, ``title``
        The page (default-language uid) and its title as indexed.

    ``url``
        Absolute URL of the page in the request language, on the site's
        frontend base (:ref:`configuration-urls`), with the route arguments it
        was indexed with: a detail page of a record links to that record.

    ``excerpt``
        Plain text: up to 200 characters around the first search word in the
        indexed text (which starts with the title), or the start of the
        indexed description, plus "…" at either end where text is left out.
        It contains no markup; highlighting is up to the frontend.

    ``section``
        The page on the first level below the site root that the result is on
        or below, with its title in the request language, or ``null`` for the
        site root. Use its ``uid`` as ``section`` parameter to search only
        there.

Access and languages
====================

*   Only pages of the request site and its language are found: the index of
    each language holds the pages as rendered in it. A page served in a
    fallback language is not indexed in that language (indexed_search skips
    pages with fallback content).
*   Like the plugin, a result is shown only to visitors with the frontend user
    groups it was indexed with: a logged-in member finds the pages TYPO3
    rendered for the groups of the member. Render protected pages logged in to
    index them.
*   Pages that are hidden, scheduled, deleted or protected for other groups
    since they were indexed, below an ancestor that hides its subpages, no
    longer available in the request language or of a type headless_pages
    does not deliver (a page that became a folder) are left out before
    paging, so ``totalItems`` and the pages stay exact.

Limits
======

*   Pages only: documents indexed from links (PDF and others), records of
    indexing configurations, external URLs and pages rendered as another page
    type (``typeNum``) are not searched.
*   Search options of the plugin's extended form (search type, sort order,
    grouping, media types) are fixed. Mount point paths are not reproduced:
    a page of a mount point links to its own URL.
*   Search statistics are not written, and responses are never cached
    (``Cache-Control: private, no-store``): results change with the index and
    depend on the visitor's groups.
*   indexed_search's search classes are internal to TYPO3. The extension uses
    them as they are on TYPO3 13.4 and 14.3 and is tested against both.
