..  _deployment:

==========
Deployment
==========

A production profile for TYPO3 behind a reverse proxy, serving a headless
frontend. The repository exercises it in CI on TYPO3 13.4 and 14.3: a clean
installation without optional dependencies
(``Tests/Deployment/clean-install.sh``), and the nginx recipe below, the
scheduled clean-up, its recovery of a crashed submission and the health
command against the test site (``Tests/Http/deployment.test.ts``).

Checklist
=========

#.  Run TYPO3 in the ``Production`` context, with ``SYS.displayErrors`` off
    and TCA API's ``tca_api.debugMode`` off: errors answer a generic body and
    are logged (see `Failures and logging`_).
#.  Tell TYPO3 about the reverse proxy, see `Reverse proxy`_.
#.  Serve the frontend and the API on one origin, or configure CORS for
    reads only, see `Origins, CORS and cookies`_.
#.  Let shared caches store public responses only, see `Shared caches`_.
#.  Put TCA API's response cache on a backend all web servers share, see
    `Response cache`_.
#.  With forms, schedule the clean-up, see `Scheduled clean-up and recovery`_,
    and monitor them, see `Monitoring forms`_.
#.  With forms or password recovery, configure a mail transport, see `Mail`_.
#.  Limit submissions at the proxy or WAF, see `Rate limits`_.

Clean installation
==================

The extension needs only TCA API, ``typo3/cms-core``, ``-frontend``,
``-backend`` and ``-seo``. A site without the optional packages serves pages,
content, navigation, bootstrap and sitemaps; the resources of a missing
package are not served (``404``) and not in the OpenAPI document, and their
CLI commands don't exist:

==============================  ==============================================================
Package                         Without it
==============================  ==============================================================
``typo3/cms-form``              No ``headless_forms``, no ``tca-api-headless:forms:clean-up``
``typo3/cms-felogin``           No ``headless_session``, ``headless_password_*``
``typo3/cms-indexed-search``    No ``headless_search``
``typo3/cms-redirects``         The path lookup answers no redirects
``b13/container``               No nested regions of container elements
==============================  ==============================================================

Install as in :ref:`installation`, then set up the database and flush the
caches, also after every update:

..  code-block:: bash

    vendor/bin/typo3 extension:setup
    vendor/bin/typo3 cache:flush

Reverse proxy
=============

TYPO3 trusts the forwarded headers of the proxies it knows only:

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP'] = '10.0.0.10';
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyHeaderMultiValue'] = 'last';
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['trustedHostsPattern'] = 'cms\.example\.org';

*   Without ``reverseProxyIP``, every request comes from the proxy's address:
    core's login rate limit (``FE.loginRateLimit``) then locks out every
    visitor at once after a few failed logins.
*   With TLS terminated at the proxy, ``X-Forwarded-Proto`` tells TYPO3 the
    scheme (or set ``reverseProxySSL``). TYPO3 marks its session cookies
    secure only for requests it knows are HTTPS.
*   The site base is the host visitors and the frontend use. Pages, links and
    redirects carry absolute URLs built from it, see
    :ref:`configuration-urls`.

The recipe for nginx terminates TLS, forwards host, scheme and client address,
caches public API responses for a minute, never caches or serves cached
responses to requests with a session, credentials or the preview header, and
limits submissions per client. Responses of TYPO3 carry
``Vary: Origin, X-Locale``, which nginx honours. TYPO3 matches the site by the
forwarded scheme too: a request it takes for ``http`` doesn't reach an
``https`` site base.

..  literalinclude:: nginx.conf
    :language: nginx
    :caption: nginx.conf (http context)

Origins, CORS and cookies
=========================

Sessions work on one origin only: frontend user logins and editor previews
send TYPO3's session cookies (``fe_typo_user``, ``be_typo_user``), which a
browser sends to the TYPO3 host only. Serve the API below the frontend's
origin (the proxy forwards ``/_api/`` to TYPO3), or let a server-rendered
frontend forward the visitor's cookie, see :ref:`contract`.

*   Keep core's cookie defaults (``FE.cookieSameSite = lax``). Set
    ``FE.cookieDomain`` only to share the session between subdomains.
*   For public reads from a browser on another origin, enable TCA API's
    ``tca_api.corsEnabled`` with ``tca_api.corsOrigin`` set to that origin;
    keep ``tca_api.corsAllowCredentials`` off.
*   Forms accept submissions from the site's origin, the origin of
    :confval:`tca-api-headless-frontendbase` and
    :confval:`tca-api-headless-forms-allowedorigins` only; login and password
    recovery from the first two.
*   ``tca_api.openApiExposed`` and ``tca_api.swaggerUiEnabled`` decide who
    reads the OpenAPI document and the Swagger UI; generate client types at
    build time with ``vendor/bin/typo3 tca-api:openapi <site>`` instead.

Shared caches
=============

A shared cache (CDN, proxy) may store a response without ``Cache-Control``,
for the time it is configured to. Every other response says that no cache may
keep it:

==============================================  ==================================
Response                                        Cache-Control
==============================================  ==================================
Anonymous reads (pages, navigation, bootstrap)  none: public
Any API response to a logged-in frontend user   ``private, no-store``
Preview (``X-TCA-API-Preview``)                 ``private, no-store``
Forms                                           ``no-store``
Login, password recovery, search                ``private, no-store``
==============================================  ==================================

On TYPO3 13.4, responses to a request with a backend session carry
``no-cache, no-store`` instead.

The cache must not serve a stored public response to a request with a
session, an ``Authorization`` header or the preview header either: it would
answer a member with what anonymous visitors see. Skip the cache for such
requests (``proxy_cache_bypass`` in the recipe), or key it by them. A shared
cache keeps a response for as long as it is configured to, also after an
editor changed the page: keep the lifetime short, TCA API's response cache
is flushed on every edit.

Response cache
==============

:confval:`tca-api-headless-cache-enabled` stores responses in TCA API's cache
``tca_api`` (database backend by default, cache group ``pages``), see
:ref:`configuration-caching`. With several web servers, all of them must
share it, e.g. the database backend or Redis, or a flush on one server leaves
stale entries on the others. The same applies to core's ``ratelimiter`` cache
(a file backend by default), whose login and recovery limits are otherwise
counted per server.

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['tca_api']['backend']
        = \TYPO3\CMS\Core\Cache\Backend\RedisBackend::class;
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['tca_api']['options']
        = ['hostname' => 'redis', 'database' => 3];

Scheduled clean-up and recovery
===============================

Form interactions live in the database tables
``tx_tcaapiheadless_form_interaction`` and ``tx_tcaapiheadless_form_attempt``.
Schedule the clean-up on one server, every few minutes:

..  code-block:: text
    :caption: crontab

    */5 * * * * /var/www/html/vendor/bin/typo3 tca-api-headless:forms:clean-up

Or as a task of EXT:scheduler that runs the command. Each run prints what it
did and exits ``0``:

*   A submission whose request died (a crashed PHP worker, a timeout) holds
    its interaction as ``processing`` until its lease (30 seconds) or deadline
    (two minutes) runs out. The clean-up then ends it as ``failed``
    (``processing_orphaned``, ``outcome`` ``partial`` if a finisher with an
    effect ran, else ``unknown``); resuming the interaction answers that.
    It never runs the finishers again, see :ref:`forms`.
*   Interactions are deleted once expired (15 minutes after they began,
    submitted ones a day after the submission began), with the files of their
    uploads in the quarantine folder, and so are orphaned quarantine folders.

Without the clean-up, abandoned submissions stay ``processing`` (clients
keep getting ``202``) and the tables grow. After restoring a database backup,
interactions of the time after the backup are gone: their clients get ``410``
and begin again.

Monitoring forms
================

The health command prints how many interactions are in which state and when
the clean-up last ran, and exits ``1`` when one is above its threshold. Let
any monitor run it, e.g. every five minutes on one server:

..  code-block:: bash

    vendor/bin/typo3 tca-api-headless:forms:health --max-failed=10

..  code-block:: text
    :caption: Output, exit code 1

    active: 12
    processing: 0
    orphaned: 1
    completed: 140
    failed: 3
    expired: 4
    clean-up: 1260 seconds ago
    FAILED: orphaned 1 is above 0
    FAILED: the clean-up ran 1260 seconds ago, more than 900

==========================  =========  ==================================================
Option                      Default    Counts
==========================  =========  ==================================================
``--max-active``            none       Interactions that accept submissions
``--max-processing``        none       Submissions running their finishers
``--max-orphaned``          ``0``      Runs past their lease or deadline the clean-up
                                       has not ended yet: it doesn't run or fails
``--max-completed``         none       Completed submissions, kept a day for retries
``--max-failed``            none       Failed submissions, kept a day for retries: a
                                       failing mail server or finisher
``--max-expired``           none       Expired interactions the clean-up has not
                                       deleted yet
``--max-clean-up-age``      ``900``    Seconds since the last clean-up; one that never
                                       ran fails
==========================  =========  ==================================================

An empty value (``--max-orphaned=``) turns a default off. The output holds
counters only, nothing of an interaction.

The extension logs through TYPO3's logging API, on the channel
``MaikSchneider.TcaApiHeadless``: an error for every failed submission, a
warning for every run the clean-up ends and for a run that lost its claim
meanwhile (a finisher took longer than the lease), and the result of every
clean-up as info. TYPO3's default writer keeps warnings and errors in
``var/log``; for the info entries, or another writer, configure the channel:

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['LOG']['MaikSchneider']['TcaApiHeadless']['writerConfiguration'] = [
        \Psr\Log\LogLevel::INFO => [
            \TYPO3\CMS\Core\Log\Writer\FileWriter::class => ['logFileInfix' => 'headless'],
        ],
    ];

An entry names the interaction's uid, the form's content element, site,
language, the failure ``code`` and ``outcome``, and the class and code of the
exception, never its message (it may quote a submitted value, e.g. a mail
address), the ``state`` handle, the ``requestId`` or anything submitted.
Entries rotate with the installation's logs; interactions are deleted by the
clean-up, see `Scheduled clean-up and recovery`_. Exceptions TYPO3 or a
finisher logs itself (e.g. finisher exceptions on TYPO3 14) keep their
message.

When a visitor reports a failed submission:

#.  Ask for the time, the page and the ``requestId`` if the client shows it,
    never for the ``state``: it is the only key to the interaction, and
    whoever has it can resume it and read its answer.
#.  Find the interaction by the log entry of that time, or by the
    ``requestId``: ``SELECT uid, form, status, http_status, created FROM
    tx_tcaapiheadless_form_interaction WHERE request_id = '<requestId>';``
#.  Read the ``outcome``: ``none`` means nothing took effect, the visitor
    can submit again; ``partial`` or ``unknown`` means a record or a mail may
    exist, check there first.
#.  Don't copy the columns ``response`` and ``form_state`` into a ticket:
    stored answers carry submitted values, the form state holds them
    encrypted. The status columns and the log carry none.

Mail
====

The mail finishers of forms and the password recovery send through TYPO3's
mailer: configure ``MAIL.transport`` (e.g. ``smtp``),
``MAIL.defaultMailFromAddress`` and ``MAIL.defaultMailFromName`` (or felogin's
``felogin.emailFrom`` and ``felogin.emailFromName``). Without a sender address
and name, password recovery answers ``500`` ``incomplete_configuration``. A
finisher whose mail fails ends the interaction as ``failed``, with ``outcome``
``partial`` if a finisher with an effect ran before, else ``unknown``: the
mail server may have taken the mail all the same.

Failures and logging
====================

TCA API answers its own errors as JSON, without details while
``tca_api.debugMode`` is off. Other exceptions reach TYPO3's exception
handler, which in the Production context shows no details and logs them
through the installation's ``LOG`` writers. A processor error of a file
leaves that file out and logs it; with ``tca_api.debugMode`` on, it fails the
response instead. Form answers name their failure in ``code`` (see
:ref:`forms`); failed submissions are logged, see `Monitoring forms`_.

Rate limits
===========

The API caps what one request and one interaction may do (submission size,
attempts, uploads), but not how many requests a client sends: limit them at
the proxy or WAF, at least the ``POST`` requests of forms, login and password
recovery (the recipe answers ``429`` beyond 30 a minute per address, with a
burst of 10). Core's login rate limit and felogin's recovery limit apply as
well.
