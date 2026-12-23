..  _deployment:

=========================
Deploy behind a proxy
=========================

Before going live
=================

#.  Use TYPO3's ``Production`` context. Turn ``SYS.displayErrors`` and
    ``tca_api.debugMode`` off.
#.  Configure trusted proxy addresses and the public scheme/host.
#.  Serve session-based features through one origin.
#.  Bypass shared caches for sessions, credentials and previews.
#.  Share TYPO3 cache backends between web servers.
#.  Schedule form clean-up and monitor its health command.
#.  Configure mail, backups, log retention and proxy rate limits.

Configure the reverse proxy
===========================

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP'] = '10.0.0.10';
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyHeaderMultiValue'] = 'last';
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['trustedHostsPattern'] = 'cms\\.example\\.org';

Replace the proxy IP and host. Without a trusted proxy, login limits count
all visitors as one client. Forward the real host, scheme and client address.
With TLS termination, use ``X-Forwarded-Proto`` or ``reverseProxySSL`` so
TYPO3 sets secure cookies and matches an HTTPS site base.
See :doc:`../Configuration/FrontendHost` for generated URL rules.

The nginx recipe below terminates TLS and caches anonymous API reads briefly.
Adjust certificates, upstream address and limits for your installation.

..  literalinclude:: nginx.conf
    :language: nginx
    :caption: nginx.conf (http context)

Origins and cookies
===================

For browser sessions, proxy every language's API path below the frontend
origin. If the frontend runs on another host than the TYPO3 site base, that
proxy sends TYPO3's site host upstream (``proxy_set_header Host
cms.example.org``, and the same in ``X-Forwarded-Host`` or none at all) and
passes the browser's ``Origin`` header unchanged; form and password recovery
checks compare it with ``frontendBase``. Alternatively, forward cookies from a
server-rendered frontend as shown in :doc:`../Frontend/Sessions`. Keep
``FE.cookieSameSite = lax``;
change ``FE.cookieDomain`` only when deliberately sharing a session between
subdomains.

For public cross-origin browser reads, set ``tca_api.corsEnabled`` and an
explicit ``tca_api.corsOrigin``; keep ``tca_api.corsAllowCredentials`` off.
Form submissions also need an accepted origin: the site, ``frontendBase``
or ``forms.allowedOrigins``. Password recovery accepts the first two only.
CORS does not make cross-origin sessions supported.

Set ``tca_api.openApiExposed`` and ``tca_api.swaggerUiEnabled`` deliberately.
You can export the contract with ``tca-api:openapi`` instead of exposing it.

..  _deployment-crawlers:

Crawlers and agents
===================

Every answer of a headless resource (below the API prefix of the site or of a
language, the resource segment starts with ``headless_``), errors included,
carries ``X-Robots-Tag: noindex, nofollow``: search engines index the
frontend's pages, not their API answers. Other resources, the entrypoint and
the OpenAPI document keep their headers. To let ``/_api`` be indexed anyway,
remove the header at the proxy (``proxy_hide_header X-Robots-Tag``). A
frontend that serves API answers as its own files, such as ``/llms.txt`` or
``/sitemap.xml``, passes on whichever of these headers it forwards: the Astro
examples of this manual forward only ``Content-Type``.

The same answers link the contract in a ``Link`` header, on the request host
below the API prefix of the request, next to TCA API's own links:

..  code-block:: text

    Link: <https://cms.example.org/_api/openapi.json>; rel="service-desc"; type="application/json"
    Link: <https://cms.example.org/_api/headless_llms>; rel="describedby"; type="text/markdown"

``service-desc`` is left out when ``tca_api.openApiExposed`` is ``DISABLED``,
``describedby`` when the site doesn't serve :doc:`headless_llms
<../Endpoints/Llms>`. The frontend's ``robots.txt`` stays the frontend's job.
Keep both headers when a proxy caches answers; ``Link`` is listed in
``Access-Control-Expose-Headers`` for cross-origin reads.

Shared caches
=============

..  list-table::
    :header-rows: 1
    :widths: 60 40

    *   - Response
        - Cache-Control
    *   - Anonymous page, navigation, bootstrap or JSON sitemap
        - No header; proxy policy decides
    *   - API response to a logged-in frontend user
        - ``private, no-store``
    *   - Editor preview
        - ``private, no-store``
    *   - Forms
        - ``no-store``
    *   - Login, recovery and search
        - ``private, no-store``

TYPO3 13.4 can send ``no-cache, no-store`` for backend sessions instead.
Never serve an anonymous cached response to a request with session cookies,
``Authorization`` or ``X-TCA-API-Preview``. Honour ``Vary: Origin, X-Locale``
and ``Set-Cookie``. Keep public TTLs short: a TYPO3 edit does not purge a CDN
or proxy cache. XML sitemaps bypass TYPO3's response cache.

Share the ``tca_api`` response cache and core's ``ratelimiter`` backend
between all web servers. The default response cache is database-backed;
core's rate limiter otherwise uses files and counts per server.
For Redis, for example:

..  code-block:: php

    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['tca_api']['backend']
        = \TYPO3\CMS\Core\Cache\Backend\RedisBackend::class;
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['tca_api']['options']
        = ['hostname' => 'redis', 'database' => 3];
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['ratelimiter']['backend']
        = \TYPO3\CMS\Core\Cache\Backend\RedisBackend::class;
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['caching']['cacheConfigurations']['ratelimiter']['options']
        = ['hostname' => 'redis', 'database' => 4];

See :doc:`../Configuration/Caching` for invalidation and scheduled expiry.

Schedule form clean-up
======================

..  code-block:: text
    :caption: crontab, on one server

    */5 * * * * /var/www/html/vendor/bin/typo3 tca-api-headless:forms:clean-up

You can also schedule this command with EXT:scheduler. It requires EXT:form.
It deletes expired interactions, attempts and quarantined uploads, including
orphaned quarantine folders. Interactions normally expire after 15 minutes;
submitted results stay for a day for retries.

A crashed submission remains ``processing`` until its lease (30 seconds) or
deadline (two minutes) expires. Clean-up ends it as ``failed`` with
``processing_orphaned`` and ``outcome: partial`` if an effectful finisher ran,
otherwise ``unknown``. It never reruns finishers. Without clean-up, clients
can remain on ``202`` indefinitely and storage grows. Restoring a database
backup can remove recent interactions: their clients receive ``410``.

Monitor forms
=============

..  code-block:: bash

    vendor/bin/typo3 tca-api-headless:forms:health --max-failed=10

The command prints counters and the age of the last clean-up. Exit ``0``
means thresholds are met; ``1`` means unhealthy. Run it from your monitor.

..  list-table::
    :header-rows: 1
    :widths: 35 15 50

    *   - Option
        - Default
        - Counts
    *   - ``--max-active``
        - none
        - Interactions accepting submissions
    *   - ``--max-processing``
        - none
        - Running submissions
    *   - ``--max-orphaned``
        - ``0``
        - Runs beyond their lease or deadline
    *   - ``--max-completed``
        - none
        - Stored completed submissions
    *   - ``--max-failed``
        - none
        - Stored failed submissions
    *   - ``--max-expired``
        - none
        - Expired interactions awaiting deletion
    *   - ``--max-clean-up-age``
        - ``900``
        - Seconds since clean-up; never run is unhealthy

An empty option value, for example ``--max-orphaned=``, disables its default.
The output contains counters, not submitted data.

Mail and diagnostics
====================

Configure ``MAIL.transport``, ``MAIL.defaultMailFromAddress`` and
``MAIL.defaultMailFromName``. Password recovery can use ``felogin.emailFrom``
and ``felogin.emailFromName`` instead; missing sender configuration answers
``500 incomplete_configuration``. A mail failure may still mean the server
accepted the message. Check the interaction outcome before resubmitting.

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['LOG']['MaikSchneider']['TcaApiHeadless']['writerConfiguration'] = [
        \Psr\Log\LogLevel::INFO => [
            \TYPO3\CMS\Core\Log\Writer\FileWriter::class => ['logFileInfix' => 'headless'],
        ],
    ];

The channel logs failed submissions as errors, orphan recovery/lost claims
as warnings and clean-up as info. Default writers keep warnings and errors.
Entries identify the interaction UID, form, site, language, failure code,
outcome and exception class/code. They exclude exception messages, state
handles, request IDs and submitted values. Core or custom finisher logs may
still contain exception messages; protect access and retention accordingly.

For support, ask for time, page and request ID, never the state handle.
Inspect status columns, not stored ``response`` or ``form_state`` values.
For ``partial`` or ``unknown``, check database/mail/external effects before
starting again. See :doc:`../Forms/Protocol`.

Other exceptions use TYPO3's production exception handler. File processor
errors omit the file and log it; debug mode throws instead. Limit POST
traffic at the proxy/WAF; core login and recovery limits still apply. The
nginx example returns ``429`` beyond its configured per-client limit.

What costs queries
==================

Page composition batches content and menu targets. Menus that search run a
search per element. TYPO3 processes each requested image size; 13.4 performs
more processed-file lookups than 14.3. Reuse responsive profiles and enable
the response cache. Measure your own content and infrastructure before
choosing proxy TTLs or building large navigation trees.
