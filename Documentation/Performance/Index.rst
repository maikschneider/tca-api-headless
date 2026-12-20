..  _performance:

===========
Performance
===========

Budgets for pages, navigation and forms, measured on pinned fixture sizes and
enforced by tests on TYPO3 13.4 and 14.3. Queries and payload are counted in
the functional tests; latency and peak memory are measured over HTTP against
the DDEV test site.

Fixture
=======

The site ``performance`` (``Tests/Functional/Fixtures/Sites/performance``,
response cache on, created by ``ddev init-typo3``) has the pinned pages of
``Tests/Functional/Fixtures/Performance``:

========  ===================================================================
Page      Content
========  ===================================================================
9001      1 section
9002      10 sections
9003      50 sections
9004      1 page menu (``menu_pages`` with two pages)
9005      10 page menus
9006      Forms with 1, 10 and 50 ``ContentElement`` elements, each showing
          a text of its own and followed by a required text field, and a
          confirmation showing a content element (``budget-<n>.form.yaml``
          of the forms fixture)
========  ===================================================================

A section is a text and media element with two images, two categories and a
link to a page, and a shortcut to a shortcut to a text and a fallback-type
element on a storage page: two content elements on the page and three nested
ones.

Query budgets
=============

Counted for the whole request, from the site's middleware to the response
(``Tests/Functional/Performance/PageBudgetTest.php``,
``Tests/Functional/Form/FormQueryCountTest.php``). Every count is the same for
1, 10 and 50 sections or content elements:

=================================================  =======
Request                                            Queries
=================================================  =======
Page, not cached yet                               54
Page with 1 or 10 page menus, not cached yet       33
Page, cache hit                                    1
Page preview (never cached)                        42
Form, new interaction                              15
Form, submission answered with errors              18
Form, submission that runs the finishers           21
=================================================  =======

The budgets of the other composition steps (breadcrumbs, categories,
containers, shortcuts, file links, navigation, bootstrap) live in their own
``*QueryCountTest``; none of them grows with the number of records.

Two costs grow with the content, both outside the batched composition:

*   A menu that searches (recently updated, related or categorized pages,
    categorized content) runs its search on its own; the pages it finds are
    read together with those of the other menus.
*   Images are processed by TYPO3's file abstraction layer. TYPO3 14.3 reads
    the processed files of an image once per request; TYPO3 13.4 looks up each
    size of an image per file reference, 7 queries per section of the fixture.

A section adds at most 3.3 KB to the response body.

Measurements
============

``Tests/Http/performance.test.ts`` prints these tables. *Cold* is the first
request after ``typo3 cache:flush --group pages``, *warm* the median of the next
ten requests (cache hits; forms are never cached), *preview* the median of ten
preview requests of an administrator. Memory is the peak of the request, with
``public/index.php`` run by the PHP CLI of the web container with OPcache, cold
and warm alike. Cold requests vary by about 100 ms between runs; the tables
show one run each.

Hardware: 4 vCPU AMD EPYC-Rome, 8 GB RAM; DDEV 1.25 with nginx-fpm, PHP 8.2,
MariaDB 11.8.

..  rubric:: TYPO3 14.3

==========================  =========  =======  =======  =======  =======
Request                     Payload    Cold     Warm     Preview  Memory
==========================  =========  =======  =======  =======  =======
Page, 1 section             4.9 KB     228 ms   30 ms    94 ms    14.9 MB
Page, 10 sections           35.4 KB    124 ms   25 ms    104 ms   14.9 MB
Page, 50 sections           171.1 KB   228 ms   27 ms    178 ms   14.9 MB
Navigation                  1.9 KB     57 ms    26 ms    –        14.9 MB
Form, 1 content element     1.1 KB     191 ms   69 ms    –        14.9 MB
Form, 50 content elements   37.2 KB    126 ms   107 ms   –        14.9 MB
==========================  =========  =======  =======  =======  =======

..  rubric:: TYPO3 13.4

==========================  =========  =======  =======  =======  =======
Request                     Payload    Cold     Warm     Preview  Memory
==========================  =========  =======  =======  =======  =======
Page, 1 section             4.9 KB     244 ms   31 ms    98 ms    14.5 MB
Page, 10 sections           35.4 KB    168 ms   24 ms    133 ms   14.5 MB
Page, 50 sections           171.1 KB   441 ms   23 ms    441 ms   14.5 MB
Navigation                  1.9 KB     45 ms    23 ms    –        14.5 MB
Form, 1 content element     1.1 KB     160 ms   54 ms    –        14.5 MB
Form, 50 content elements   37.3 KB    138 ms   97 ms    –        14.5 MB
==========================  =========  =======  =======  =======  =======

The peak memory is that of TYPO3's bootstrap: composing 50 sections stays
below it. TYPO3 13.4 composes large pages slower because of its image lookups.

The HTTP check fails a request that is slower than 3 s cold, 250 ms as a
cache hit, 2 s as a preview, or needs more than 32 MB: ceilings that catch a
regression by an order of magnitude, not a slow CI runner.

Before and after
----------------

Forms read the content of their ``ContentElement`` elements together since
0.8.0; before, each element cost its own read (TYPO3 14.3):

==========================  ==================  ==================
Form                        Before              After
==========================  ==================  ==================
Queries, 1 / 10 / 50        15 / 51 / 211       15 / 15 / 15
Warm, 50 content elements   502 ms              107 ms
==========================  ==================  ==================

Running the measurements
========================

..  code-block:: bash

    ddev init-typo3
    ddev restart
    ddev exec vendor/bin/phpunit Tests/Functional/Performance
    ddev exec vendor/bin/phpunit Tests/Functional/Form/FormQueryCountTest.php
    cd Tests/Http
    BE_SESSION="$(ddev be-session admin | cut -d= -f2-)" PERFORMANCE_CHECKS=1 bun test performance.test.ts
