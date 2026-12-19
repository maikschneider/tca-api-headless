..  _readiness:

=========================
Production use-case matrix
=========================

The 1.0.0 scope is core TYPO3 page delivery, maximum headless EXT:form
support and the documented :ref:`extension points <extension-points>`.
A pilot project is not a release prerequisite. The reference consumers are
the server-rendered Astro demo in ``demo/`` and the static website in
``website/``.

Every required page, form and extension-point row below has API tests on both
cores and a reference consumer that exercises it; the operational scenarios
list their automated evidence and consumer proof separately. A functional test
proves the API; it does not prove a frontend consumes it, so a row without
consumer proof is marked **Gap** and blocks acceptance, even when its API
tests pass. Releasing 1.0.0 is a separate gate, not implied by this matrix.

Evidence and release gate
=========================

Paths below are relative to the repository. Test names in the API column
are relative to ``Tests/Functional/`` and include the ``Test.php`` suffix.
The ``Functional`` jobs in ``.github/workflows/tests.yml`` select every
listed functional test on TYPO3 13.4 and 14.3. The same workflow's ``HTTP``
jobs run ``Tests/Http``, build the demo and run both ``demo/tests/*.test.ts``
and ``demo/tests/*.browser.ts`` against each core. These are configured
checks; acceptance requires their successful runs on the exact candidate
commit, not an older green run.

Website paths below use ``website/tests/showcases.spec.ts`` and
``website/tests/smoke.spec.ts``. They build from TYPO3's API, then test the
extracted artifact with TYPO3 stopped. ``website.yml`` runs them on TYPO3
13.4 and 14.3 and requires both builds to be identical.

Every gap needs a follow-up in the 1.0.0 milestone; recording a gap does not
waive it. No row is marked **Gap**. Behaviour that differs between the cores
or is not offered at all is listed under :ref:`readiness-limits`.

Required page-delivery use cases
================================

..  list-table::
    :header-rows: 1
    :widths: 28 37 35

    *   -   Required use case
        -   API evidence on both cores
        -   Reference-consumer evidence
    *   -   Site opt-in, page scope and path lookup
        -   ``Api/EnabledSiteTest.php``, ``Api/DisabledSiteTest.php``,
            ``Page/PathLookupTest.php``
        -   ``demo/tests/demo.test.ts``: home, subpage, missing path;
            website recorded lookup examples
    *   -   Backend-layout regions and page properties
        -   ``Page/ComposePageTest.php``, ``Page/PagePropertiesTest.php``
        -   Demo home; website quick-start regions and specimen
    *   -   Built-in catalog, fallback and shortcut content
        -   ``Page/ContentTypesTest.php``, ``Content/ContentCatalogTest.php``
        -   ``demo/tests/demo.test.ts``: content-types;
            ``demo/tests/catalog.test.ts``: project catalog
    *   -   Nested b13/container content
        -   ``Content/ContainerTest.php``, ``Page/ContainerQueryCountTest.php``
        -   ``demo/tests/pages.test.ts``: ``/grid/`` renders nested regions,
            a container of another page through a shortcut and a
            self-referencing one once, connected (DE) and free (FR)
            translations, and an editor's workspace preview of changed, new
            and moved children
    *   -   Core menu content elements
        -   ``Content/MenuTest.php``, ``Content/MenuParityTest.php``
        -   ``demo/tests/pages.test.ts``: every core menu of ``/menus``, the
            pages, section and categorized-content menus in German, and a
            shortcut to a menu
    *   -   Navigation, current/active state, spacers and hasSubpages
        -   ``Navigation/NavigationTreeTest.php``,
            ``Navigation/NavigationStateTest.php``,
            ``Navigation/NavigationPresentationTest.php``
        -   Demo home, section/child and shortcut navigation;
            ``demo/tests/pages.test.ts``: subpages beyond the depth limit
            marked (also in German), only left-out subpages not, spacers as
            unlinked entries with the site setting
    *   -   Connected, fallback and free languages; availability and hreflang
        -   ``Page/FreeModeTest.php``, ``Page/LanguageAvailabilityTest.php``,
            ``Page/LanguageVersionsTest.php``
        -   Demo EN/DE; ``demo/tests/pages.test.ts``: free mode without
            fallback (FR) with its own content and ``404`` for untranslated
            pages, free mode with fallback (ES) and fallback mode (IT) with
            the default content; ``demo/tests/form.browser.ts``: the form of a
            free-mode page; website translation showcase and fallback
            specimen
    *   -   Page/ancestor/group restrictions, private responses
        -   ``Acceptance/AccessTest.php``, ``Cache/AudienceCacheTest.php``,
            ``Http/PrivateUserResponsesTest.php``
        -   Demo members pages and anonymous controls in EN/DE
    *   -   Breadcrumbs and language switcher
        -   ``Page/BreadcrumbsTest.php``, ``Page/LanguageVersionsTest.php``
        -   Demo bootstrap/language switcher; website route smoke
    *   -   SEO, Open Graph, Twitter and resolved page titles
        -   ``Page/PageMetaTest.php``, ``Page/PageTitleTest.php``
        -   Demo meta/title/Twitter cases; website canonical, alternates and JSON-LD
    *   -   Resolved links, frontendBase, shortcut and redirect targets
        -   ``Page/PageTargetTest.php``, ``Page/PathRedirectTest.php``,
            ``Routing/FrontendBaseTest.php``
        -   Demo redirects, cross-site URL-only targets and file-link controls;
            website base-path smoke
    *   -   Configured error-page content and status
        -   ``Page/ErrorPageTest.php``
        -   Demo missing paths in EN/DE; static artifact 404
    *   -   Portable Text, lists, tables, code and core RTE marks
        -   ``Content/BodytextTest.php``, ``Content/TableParityTest.php``
        -   Demo home code/table assertions; website content showcase
    *   -   Responsive images and core local/online media
        -   ``Content/ImageProfilesTest.php``, ``Content/MediaTest.php``,
            ``Content/MediaParityTest.php``
        -   ``demo/tests/demo.test.ts``, ``demo/tests/media.browser.ts``;
            website images
    *   -   File links and static/folder/category collections
        -   ``Content/FileLinksParityTest.php``, ``Content/FileCollectionsTest.php``
        -   Website downloads; ``demo/tests/pages.test.ts``: the sortings of
            file links, static, folder, recursive folder and category
            collections, sorted together with referenced files; restricted
            collections list nothing
    *   -   Scoped categories on pages, content and domain records
        -   ``Content/CategoriesTest.php``,
            ``ExtensionPoints/ThirdPartyResourceTest.php``
        -   Demo catalog categories; ``demo/tests/extensions.test.ts``:
            event categories with their parents
    *   -   Public bootstrap and JSON/XML page sitemaps
        -   ``Bootstrap/BootstrapTest.php``, ``Sitemap/SitemapTest.php``
        -   Demo bootstrap and sitemap crawler; website build pipeline
    *   -   Native felogin login, logout and password recovery
        -   ``Login/SessionTest.php``, ``Login/PasswordRecoveryTest.php``
        -   ``demo/tests/session-search.browser.ts``: native wrong-password,
            login/logout and protected EN/DE journeys; recovery request,
            reset through the link of the real mail, policy rejection,
            one-time link, an existing session of the user ended, old password
            rejected and new one accepted. The journey sets the site's
            ``frontendBase`` to the demo and opens the mail link unchanged
    *   -   indexed_search results, paging, languages and access
        -   ``Search/SearchTest.php``, ``Search/WithoutIndexedSearchTest.php``
        -   ``demo/tests/session-search.browser.ts``: ``/search`` and
            ``/de/search`` over an index filled through TYPO3's frontend
            (``ddev index-search``): highlighted results, result pages,
            invalid page, EN/DE result links, member-only result hidden
            from anonymous visitors
    *   -   Administrator hidden/scheduled/workspace preview and backend View
        -   ``Page/PreviewTest.php``, ``Routing/ViewLinkTest.php``
        -   Demo hidden-page preview with a real backend session;
            ``demo/tests/editor.test.ts``: a DataHandler edit in a workspace,
            the backend's View link of the page (``ddev view-link``) opening
            the demo, the preview there, visitors kept on the cached live
            page, then published (``ddev publish-workspace``) for everyone

Required EXT:form use cases
==========================

Maximum support means every core element, validator, finisher,
variant/condition and v13 hook/v14 event that works without Fluid rendering.
The supported profile and explicit rejection rules are in :ref:`forms`.
It does not mean executing arbitrary Fluid or plugin output.

..  list-table::
    :header-rows: 1
    :widths: 28 37 35

    *   -   Required use case
        -   API evidence on both cores
        -   Reference-consumer evidence
    *   -   Multi-step navigation, validation and structured/nested values
        -   ``Form/FormStepsTest.php``, ``Form/FormInteractionTest.php``
        -   ``demo/tests/form.browser.ts``: application and address-adapter flows
    *   -   Variants/conditions and hooks/events
        -   ``Form/FormVariantsTest.php``, ``Form/FormHooksTest.php``
        -   ``demo/tests/matrix-form.browser.ts``: conditional page/field changes,
            hook-modified placeholder, retained value and persisted effects
    *   -   Scalar fields, native validators and client-submitted Hidden
        -   ``Form/FormScalarFieldsTest.php``
        -   Demo callback form: tel/url/number/hidden, native error and correction
    *   -   Checkbox, radio, single/multiple selects
        -   ``Form/FormChoiceFieldsTest.php``
        -   Demo preferences: group errors, retained choices and completion
    *   -   Localized CountrySelect
        -   ``Form/FormCountrySelectTest.php``
        -   Demo shipping form, country labels/codes and required error
    *   -   Date and deprecated DatePicker
        -   ``Form/FormDateFieldsTest.php``
        -   Demo appointment form: formats, invalid date, correction
    *   -   Password/AdvancedPassword, protected server-side retention
        -   ``Form/FormPasswordFieldsTest.php``
        -   Demo account form: confirmation error, cleared password, later PIN
    *   -   StaticText and rich labels
        -   ``Form/FormStaticTextTest.php``
        -   Demo newsletter: plain text on 13.4, rich marks/links on 14.3,
            each compared with the real response
    *   -   SummaryPage display and edit
        -   ``Form/FormSummaryPageTest.php``
        -   Demo registration: labels, masked PIN, edit and completion
    *   -   Embedded content and confirmation content
        -   ``Form/FormContentElementTest.php``
        -   Demo callback request: visible content, denied content absent, confirmation
    *   -   Uploads, ownership, quarantine and cleanup
        -   ``Form/FormUploadsTest.php``
        -   Demo upload form: size rejection and retention;
            ``matrix-form.browser.ts``: scan rejection on submit with the file
            still in the quarantine and no record or mail, then a clean file
            saved, attached and deleted by DeleteUploads; on 14.3 several
            files kept, added beyond the Count limit and removed, an appendix
            that cannot lose its file; on 13.4 a field of one file, which
            core's Count validator refuses as it does natively. The
            functional tests skip stored uploads on 13.4 (no real PHP
            upload), so the demo is their 13.4 evidence
    *   -   Custom elements, validators and finishers
        -   ``Form/FormAdaptersTest.php``
        -   Demo delivery: address validation, summary, lost request and CRM result
    *   -   Every core finisher and its typed result
        -   ``Form/FormFinisherResultsTest.php``
        -   Demo contact DB/mail effects, FlashMessage and Confirmation;
            ``matrix-form.browser.ts``: Redirect, Closure, ordered results,
            replacement-chain DB/mail effects, EmailToSender next to
            EmailToReceiver with their recipients, DeleteUploads after the
            finishers that use the file
    *   -   Side-effect-free editor form preview
        -   ``Form/FormPreviewTest.php``
        -   ``matrix-form.browser.ts``: authenticated ``/form-preview`` field
            outline, arbitrary pages, disabled fields, no interaction/mail/session
    *   -   Intentional finisher cancellation
        -   ``Form/FormCancellationTest.php``
        -   ``matrix-form.browser.ts``: confirmation and DB effect kept,
            cancelled mail absent
    *   -   Finisher-replacing variants, definition and prototype
        -   ``Form/FormFinisherVariantsTest.php``
        -   ``matrix-form.browser.ts``: base, selected, stored-value and prototype
            chains, persisted topics and displayed messages
    *   -   13.4 TypoScript registration / 14.3 YAML and label overrides
        -   ``Form/FormTypoScriptTest.php``
        -   ``matrix-form.browser.ts``: overrides probe with a TypoScript
            ``formDefinitionOverrides`` label applied on 13.4 and ignored on
            14.3, an ``AfterFormDefinitionLoadedEvent`` label and a core label
            override (``SYS/locallangXMLOverride`` / ``LANG/resourceOverrides``)
            on both, kept after a validation error

Required public extension points
=================================

The definitive API list is :ref:`extension-points-list`, not every service
used internally by a fixture. Fixture-only API tests are deliberately
separate from reference-consumer proof.

..  list-table::
    :header-rows: 1
    :widths: 28 37 35

    *   -   Required extension point
        -   API evidence on both cores
        -   Reference-consumer evidence
    *   -   Content-catalog overrides
        -   ``Content/ContentCatalogTest.php``
        -   ``demo/src/lib/catalog.ts`` and ``demo/tests/catalog.test.ts``
    *   -   FlexForm mappings
        -   ``Content/FlexFormTest.php``
        -   ``demo/tests/extensions.test.ts``: the event list pages by the size
            of its mapped FlexForm and the page of its route
    *   -   DomainPlugin route arguments
        -   ``ExtensionPoints/DomainPluginTest.php``
        -   ``demo/tests/extensions.test.ts``: the list plugin pages the
            resource, the detail URL fetches the event of its route
    *   -   DI-tagged page title providers
        -   ``ExtensionPoints/PageTitleProviderTest.php``
        -   ``demo/tests/extensions.test.ts``: the detail URL titled by the
            fixture's provider, not the page title
    *   -   RecordSitemap
        -   ``ExtensionPoints/RecordSitemapTest.php``
        -   ``demo/tests/extensions.test.ts``: the calendar's sitemap index
            leads to its pages and the events sitemap, each crawled
    *   -   OnlineMediaProvider and VideoPoster
        -   ``ExtensionPoints/MediaProviderTest.php``,
            ``ExtensionPoints/DisabledPosterProcessingTest.php``
        -   ``demo/tests/extensions.test.ts``: ``/media`` renders the Dailymotion
            embed URL of the fixture's provider, local videos their poster
    *   -   Own resources, access checks and cache dependencies
        -   ``ExtensionPoints/ThirdPartyResourceTest.php``,
            ``ExtensionPoints/ThirdPartyResourceCacheTest.php``,
            ``ExtensionPoints/ExtbaseRecordsTest.php``
        -   ``demo/tests/extensions.test.ts``: the calendar site through its
            generated client; the members-only event 404 anonymously and shown
            to a member, hidden/scheduled events 404; with the response cache
            on, an SQL change stays unseen and a DataHandler save
            (``ddev edit-record``) refreshes the detail URL, the list and the
            page embedding the event
    *   -   Link/RichText/ResponsiveImage/Route column processors and OpenAPI typing
        -   ``ExtensionPoints/ThirdPartyResourceTest.php``,
            ``ExtensionPoints/SharedResourceTypeTest.php``,
            ``ExtensionPoints/ExtbaseRecordsTest.php``
        -   ``demo/tests/extensions.test.ts``: the event's link, rich text, image
            and detail URL rendered through ``demo/src/api/calendar.d.ts``;
            ``demo/tests/catalog.test.ts``: the catalog's own typed processor
            output (``ModifyOpenApiDocumentEvent``)
    *   -   Embedded categories
        -   ``ExtensionPoints/ThirdPartyResourceTest.php``
        -   Demo catalog categories; ``demo/tests/extensions.test.ts``: event
            categories with their parents
    *   -   BeforeUploadLeavesQuarantineEvent
        -   ``Form/FormUploadsTest.php``
        -   ``matrix-form.browser.ts``: the fixture scanner's rejection is
            shown on the field's page before any finisher effect
    *   -   FormElementAdapter and FormFinisherAdapter
        -   ``Form/FormAdaptersTest.php``
        -   ``demo/tests/form.browser.ts``: custom address and CRM result

Operational acceptance
=======================

..  list-table::
    :header-rows: 1
    :widths: 28 37 35

    *   -   Required scenario
        -   Automated evidence
        -   Reference-consumer evidence
    *   -   TYPO3 outage and recovery
        -   ``demo/tests/demo.test.ts``: real fault proxy, read retries,
            503/no-store/Retry-After and recovery
        -   Covered by the demo on both configured HTTP lanes
    *   -   Lost form submission/answer, CORS and partial/unknown outcome
        -   ``demo/tests/recovery.browser.ts``,
            ``Tests/Http/concurrency.test.ts``,
            ``Tests/Http/deployment.test.ts``
        -   EN/DE keyboard recovery checks real DB/mail effects; no exactly-once claim
    *   -   Cache freshness after edits, moves and scheduled visibility
        -   ``Cache/InvalidationTest.php``, ``Cache/ScheduledVisibilityTest.php``
        -   ``demo/tests/editor.test.ts`` with the response cache on: an SQL
            change stays unseen until the frontend caches are flushed, a page
            save refreshes the page and the navigation of every page, a
            hidden page leaves the navigation and answers ``404``;
            ``demo/tests/extensions.test.ts`` for an own resource. The
            website rebuilds from the API on every build
    *   -   Clean installation and static artifact without TYPO3
        -   ``Tests/Deployment/clean-install.sh``, ``website.yml``
        -   ``website.yml`` restores the fixture and builds both bases on 13.4
            and 14.3, compares the generated clients, smoke-tests the
            extracted artifacts with TYPO3 stopped, and its ``parity`` job
            requires identical 13.4 and 14.3 builds; the export round trip
            stays on 14.3
    *   -   Rollback to a previous frontend artifact
        -   ``website/HOSTING.md`` rollback per host
        -   ``website/scripts/rollback.ts`` in ``website.yml``: a second build
            after an editor change, an atomic docroot swap to it and back,
            every route answering the active build's file after each swap;
            the drill never touches GitHub Pages
    *   -   Redacted diagnostics and CLI health
        -   ``Form/FormDiagnosticsTest.php`` (real log writer),
            ``Tests/Http/deployment.test.ts`` (unhealthy/reaper/healthy CLI cycle)
        -   Operator-facing proof; frontend rendering is not applicable
    *   -   Contract and performance budgets
        -   ``Tests/Http/contract.ts``, ``Tests/Http/clients.test.ts``,
            ``Tests/Http/performance.test.ts``, ``Performance/PageBudgetTest.php``
        -   Demo type comparison/check/build; website type comparison,
            recorded responses, accessibility and sampled Lighthouse

..  _readiness-limits:

Known limits
============

Where the cores differ, the API follows each core and the tests skip or adapt
the case there:

*   Link pages (doktype 3) lead to a URL on 13.4; on 14.3 also to a page and
    its section. Only 14.3 follows a link page on the way of a shortcut, and
    only there does the shortcut's cache entry expire when the page that
    link leads to starts (:ref:`resources-shortcut-pages`).
*   On 13.4 a change of the file itself flushes no cache tags (14.3 does with
    core's ``frontend.cache.autoTagging``); metadata edits flush the pages
    showing the file on both.
*   Form fields of several files exist on 14.3 only. Stored uploads are proven
    on 13.4 by the demo, not by functional tests (:ref:`forms-uploads`).
*   The StaticText ``text`` and the optional Checkbox ``richLabel`` keep bold,
    italic and links on 14.3, StaticText also lists; 13.4 sends both as plain
    text.
*   TypoScript form overrides apply on 13.4 only; 14.3 uses events and core
    label overrides (:ref:`forms-typoscript`).

Not offered by this add-on:

*   Exactly-once form submissions: a retry with the same ``requestId`` and
    body never runs the finishers again (until the interaction expires it
    gets ``202`` while they run, then the stored answer), but a system outside
    TYPO3 can take effect although its run is reported as ``partial`` or
    ``unknown`` (:ref:`forms`).
*   Cross-origin browser sessions (:ref:`login`), mount points
    (:ref:`resources-shortcut-pages`), simulated time/user groups and
    workspace preview links for visitors without a backend login
    (:ref:`preview`).
*   The rollback drill runs on CI artifacts; rolling back GitHub Pages or
    another host follows ``website/HOSTING.md``.
*   Deferred and rejected items under `Scope decisions`_.

Scope decisions
===============

There are no undecided scope items. The following classifies the former
``needs-decision`` questions; a deferred or rejected item is not silently
promoted by the phrase "core support" or "maximum EXT:form". Issue numbers
refer to the `repository tracker
<https://github.com/maikschneider/tca-api-headless/issues>`__.

..  list-table::
    :header-rows: 1
    :widths: 18 27 55

    *   -   Outcome
        -   Issues
        -   Decision
    *   -   Required
        -   44, 46, 47, 49, 50, 62, 63
        -   Cache-stable random targets on v13; bounded/cycle-safe containers;
            all core menus; depth-independent hasSubpages; 200 empty lookup;
            same-origin password login/recovery; indexed_search.
    *   -   Required
        -   65, 67, 70, 71, 72, 74, 75, 77, 107, 114, 115
        -   Native variants/hooks/events; submitted Hidden; Date/DatePicker;
            encrypted server-side passwords without final-step re-entry;
            rich labels; catalog content; quarantined uploads with caps and
            scan event; every core finisher; render-only preview; cancellation
            and finisher replacement.
    *   -   Required
        -   78, 79, 81, 84, 85, 86, 87, 88, 93, 97, 98, 130, 132, 134, 200
        -   XML/JSON sitemaps; public bootstrap; DI title providers; all core
            file collections/recursive folders; explicit image profiles;
            standard page properties; RTE code/marks/tables; redacted logging
            and CLI health; repository consumers instead of a pilot; core
            media plus public extension points. Runtime form TypoScript is
            confined to 13.4; 14.3 uses YAML, event-based definition overrides
            and core resourceOverrides for labels.
    *   -   Deferred
        -   61, 101, 103, 104, 105, 106
        -   OAuth session verification, same-site mounts, per-language frontend
            hosts/base variants, non-admin preview, simulated time/groups and
            authenticated preview sharing need a concrete project. Cross-site
            browser sessions and cross-site mounts are not promised.
    *   -   Deferred
        -   123, 124, 125, 126, 133
        -   powermail/ke_search are separate add-ons; static website search,
            generated OG cards and a full-route Lighthouse sweep are backlog.
    *   -   Deferred
        -   110, 111
        -   Upstream per-column schema adoption and custom-handler example
            corrections do not authorize a second implementation here.
    *   -   Rejected
        -   42, 92
        -   The database backend's one-second expiry overlap is accepted.
            Traffic/rate limits belong to the reverse proxy/WAF, not another
            API limiter.
    *   -   Rejected here
        -   54, 56, 57, 58, 59, 60, 100, 118, 120, 122
        -   Third-party integration logic belongs in its owning package via
            the public extension points; no advance shared workflow framework.
    *   -   Rejected
        -   108, 109, 112, 113, 116, 117, 119, 127, 128, 129
        -   No edit links, root-site directory, upstream writes, boundary-line
            break preservation, per-form generated types, asynchronous
            validation, JSON Forms renderer, more website languages, hosted
            playground or custom website domain.
    *   -   Required part / rejected remainder
        -   102, 121
        -   Cross-site shortcut URL-only targets are included in 43.
            Upload scanning is included in 75. Resumable/cloud uploads, client
            upload previews and image editing are not planned.

No Fluid/plugin output rendering, TypoScript JSON layer, mandatory frontend
framework, offline submission queue or Form.io integration is required.

Ownership and compatibility
===========================

Maik Schneider maintains this add-on and its shipped reference consumers.
Report reproducible add-on defects in this repository with TYPO3/PHP and
package versions, a minimal site/resource/form configuration, expected and
actual output and redacted diagnostics. Never include a state handle,
credentials or submitted personal data. TCA API owns the underlying resource,
authentication, serialization and OpenAPI infrastructure; TYPO3 owns the core
behaviour. Verify those dependencies before attributing a defect here.
Third-party adapters and their version compatibility belong to their owning
packages. Operators own TLS, proxy configuration, rate limits, scheduling,
mail transport, backups and log retention; frontend authors own rendering,
accessibility, consent/CSP and the handling of private responses.

Supported core lines are TYPO3 13.4 and 14.3 with the PHP and dependency ranges
in ``composer.json``; a CI matrix is evidence for its tested combinations,
not a promise for arbitrary future dependency versions. Pin dependencies for
deployment, read the changelog and rerun the matrix after an upgrade.
Dropping a supported core line is a breaking change from 1.0.0 onward.

Before 1.0.0, minor releases may break the contract when the changelog says so.
From 1.0.0, responses/OpenAPI, documented site settings and the listed public
extension points are compatibility surfaces. Additive response properties
require consumers to ignore unknown keys; removing/renaming properties,
changing their types or narrowing accepted inputs requires a major version.
Security corrections can restrict previously unintended access; they do not
promise to preserve invalid or unauthorized behaviour.

The :ref:`extension-point deprecation policy <extension-points>` requires a
minor-release changelog entry and ``E_USER_DEPRECATED`` on use before removal,
at the earliest in the next major release. PHP classes/services marked
``@internal`` and listener identifiers/order are not public API. The final
1.0.0 freeze is a separate release-readiness gate, not implied by this matrix.
