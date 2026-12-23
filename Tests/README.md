# Contributor coverage map

This map links supported workflows to API tests and reference consumers. Paths in the API column are relative to `Tests/Functional/` unless prefixed with `Tests/`. The matrix records coverage, not the result of a particular run.

Run the configured lanes in `.github/workflows/tests.yml` and `.github/workflows/website.yml` on the candidate commit. Functional and HTTP lanes cover TYPO3 13.4 and 14.3. Website tests build from each core, test the extracted artifact without TYPO3, and compare the builds. See [CONTRIBUTING](../CONTRIBUTING.md) for commands and [known limits](../Documentation/KnownProblems/Index.rst) for unsupported workflows.

## Page delivery

| Workflow | API / automated evidence | Consumer evidence |
|---|---|---|
| Site opt-in, page scope and path lookup | `Api/EnabledSiteTest.php`, `Api/DisabledSiteTest.php`, `Page/PathLookupTest.php` | `demo/tests/demo.test.ts`: home, subpage, missing path; website recorded lookup examples |
| Backend-layout regions and page properties | `Page/ComposePageTest.php`, `Page/PagePropertiesTest.php` | Demo home; website quick-start regions and specimen |
| Built-in catalog, fallback and shortcut content | `Page/ContentTypesTest.php`, `Content/ContentCatalogTest.php` | `demo/tests/demo.test.ts`: content-types; `demo/tests/catalog.test.ts`: project catalog |
| Nested b13/container content | `Content/ContainerTest.php`, `Page/ContainerQueryCountTest.php` | `demo/tests/pages.test.ts`: `/grid/` renders nested regions, a container of another page through a shortcut and a self-referencing one once, connected (DE) and free (FR) translations, and an editor's workspace preview of changed, new and moved children |
| Core menu content elements | `Content/MenuTest.php`, `Content/MenuParityTest.php` | `demo/tests/pages.test.ts`: every core menu of `/menus`, the pages, section and categorized-content menus in German, and a shortcut to a menu |
| Navigation, current/active state, spacers and hasSubpages | `Navigation/NavigationTreeTest.php`, `Navigation/NavigationStateTest.php`, `Navigation/NavigationPresentationTest.php` | Demo home, section/child and shortcut navigation; `demo/tests/pages.test.ts`: subpages beyond the depth limit marked (also in German), only left-out subpages not, spacers as unlinked entries with the site setting |
| Connected, fallback and free languages; availability and hreflang | `Page/FreeModeTest.php`, `Page/LanguageAvailabilityTest.php`, `Page/LanguageVersionsTest.php` | Demo EN/DE; `demo/tests/pages.test.ts`: free mode without fallback (FR) with its own content and `404` for untranslated pages, free mode with fallback (ES) and fallback mode (IT) with the default content; `demo/tests/form.browser.ts`: the form of a free-mode page; website translation showcase and fallback specimen |
| Page/ancestor/group restrictions, private responses | `Acceptance/AccessTest.php`, `Cache/AudienceCacheTest.php`, `Http/PrivateUserResponsesTest.php` | Demo members pages and anonymous controls in EN/DE |
| Breadcrumbs and language switcher | `Page/BreadcrumbsTest.php`, `Page/LanguageVersionsTest.php` | Demo bootstrap/language switcher; website route smoke |
| SEO, Open Graph, Twitter and resolved page titles | `Page/PageMetaTest.php`, `Page/PageTitleTest.php` | Demo meta/title/Twitter cases; website canonical, alternates and JSON-LD |
| Resolved links, frontendBase, shortcut and redirect targets | `Page/PageTargetTest.php`, `Page/PathRedirectTest.php`, `Routing/FrontendBaseTest.php` | Demo redirects, cross-site URL-only targets and file-link controls; website base-path smoke |
| Configured error-page content and status | `Page/ErrorPageTest.php` | Demo missing paths in EN/DE; static artifact 404 |
| Portable Text, lists, tables, code and core RTE marks | `Content/BodytextTest.php`, `Content/TableParityTest.php` | Demo home code/table assertions; website content showcase |
| Responsive images and core local/online media | `Content/ImageProfilesTest.php`, `Content/MediaTest.php`, `Content/MediaParityTest.php` | `demo/tests/demo.test.ts`, `demo/tests/media.browser.ts`; website images |
| File links and static/folder/category collections | `Content/FileLinksParityTest.php`, `Content/FileCollectionsTest.php` | Website downloads; `demo/tests/pages.test.ts`: the sortings of file links, static, folder, recursive folder and category collections, sorted together with referenced files; restricted collections list nothing |
| Scoped categories on pages, content and domain records | `Content/CategoriesTest.php`, `ExtensionPoints/ThirdPartyResourceTest.php` | Demo catalog categories; `demo/tests/extensions.test.ts`: event categories with their parents |
| Public bootstrap and JSON/XML page sitemaps | `Bootstrap/BootstrapTest.php`, `Sitemap/SitemapTest.php` | Demo bootstrap and sitemap crawler; website build pipeline |
| `X-Robots-Tag` and contract links of API answers | `Http/CrawlerHeadersTest.php`, `Tests/Http/deployment.test.ts` (through the nginx recipe, also cached) | Headers for crawlers and agents; frontend rendering is not applicable |
| Native felogin login, logout and password recovery | `Login/SessionTest.php`, `Login/PasswordRecoveryTest.php` | `demo/tests/session-search.browser.ts`: native wrong-password, login/logout and protected EN/DE journeys; recovery request, reset through the link of the real mail, policy rejection, one-time link, an existing session of the user ended, old password rejected and new one accepted. The journey sets the site's `frontendBase` to the demo and opens the mail link unchanged |
| indexed_search results, paging, languages and access | `Search/SearchTest.php`, `Search/WithoutIndexedSearchTest.php` | `demo/tests/session-search.browser.ts`: `/search` and `/de/search` over an index filled through TYPO3's frontend (`ddev index-search`): highlighted results, result pages, invalid page, EN/DE result links, member-only result hidden from anonymous visitors |
| Administrator hidden/scheduled/workspace preview and backend View | `Page/PreviewTest.php`, `Routing/ViewLinkTest.php` | Demo hidden-page preview with a real backend session; `demo/tests/editor.test.ts`: a DataHandler edit in a workspace, the backend's View link of the page (`ddev view-link`) opening the demo, the preview there, visitors kept on the cached live page, then published (`ddev publish-workspace`) for everyone |

## EXT:form

| Workflow | API / automated evidence | Consumer evidence |
|---|---|---|
| Multi-step navigation, validation and structured/nested values | `Form/FormStepsTest.php`, `Form/FormInteractionTest.php` | `demo/tests/form.browser.ts`: application and address-adapter flows |
| Variants/conditions and hooks/events | `Form/FormVariantsTest.php`, `Form/FormHooksTest.php` | `demo/tests/matrix-form.browser.ts`: conditional page/field changes, hook-modified placeholder, retained value and persisted effects |
| Scalar fields, native validators and client-submitted Hidden | `Form/FormScalarFieldsTest.php` | Demo callback form: tel/url/number/hidden, native error and correction |
| Checkbox, radio, single/multiple selects | `Form/FormChoiceFieldsTest.php` | Demo preferences: group errors, retained choices and completion |
| Localized CountrySelect | `Form/FormCountrySelectTest.php` | Demo shipping form, country labels/codes and required error |
| Date and deprecated DatePicker | `Form/FormDateFieldsTest.php` | Demo appointment form: formats, invalid date, correction |
| Password/AdvancedPassword, protected server-side retention | `Form/FormPasswordFieldsTest.php` | Demo account form: confirmation error, cleared password, later PIN |
| StaticText and rich labels | `Form/FormStaticTextTest.php` | Demo newsletter: plain text on 13.4, rich marks/links on 14.3, each compared with the real response |
| SummaryPage display and edit | `Form/FormSummaryPageTest.php` | Demo registration: labels, masked PIN, edit and completion |
| Embedded content and confirmation content | `Form/FormContentElementTest.php` | Demo callback request: visible content, denied content absent, confirmation |
| Uploads, ownership, quarantine and cleanup | `Form/FormUploadsTest.php` | Demo upload form: size rejection and retention; `matrix-form.browser.ts`: scan rejection on submit with the file still in the quarantine and no record or mail, then a clean file saved, attached and deleted by DeleteUploads; on 14.3 several files kept, added beyond the Count limit and removed, an appendix that cannot lose its file; on 13.4 a field of one file, which core's Count validator refuses as it does natively. The functional tests skip stored uploads on 13.4 (no real PHP upload), so the demo is their 13.4 evidence |
| Custom elements, validators and finishers | `Form/FormAdaptersTest.php` | Demo delivery: address validation, summary, lost request and CRM result |
| Every core finisher and its typed result | `Form/FormFinisherResultsTest.php` | Demo contact DB/mail effects, FlashMessage and Confirmation; `matrix-form.browser.ts`: Redirect, Closure, ordered results, replacement-chain DB/mail effects, EmailToSender next to EmailToReceiver with their recipients, DeleteUploads after the finishers that use the file |
| Side-effect-free editor form preview | `Form/FormPreviewTest.php` | `matrix-form.browser.ts`: authenticated `/form-preview` field outline, arbitrary pages, disabled fields, no interaction/mail/session |
| Intentional finisher cancellation | `Form/FormCancellationTest.php` | `matrix-form.browser.ts`: confirmation and DB effect kept, cancelled mail absent |
| Finisher-replacing variants, definition and prototype | `Form/FormFinisherVariantsTest.php` | `matrix-form.browser.ts`: base, selected, stored-value and prototype chains, persisted topics and displayed messages |
| 13.4 TypoScript registration / 14.3 YAML and label overrides | `Form/FormTypoScriptTest.php` | `matrix-form.browser.ts`: overrides probe with a TypoScript `formDefinitionOverrides` label applied on 13.4 and ignored on 14.3, an `AfterFormDefinitionLoadedEvent` label and a core label override (`SYS/locallangXMLOverride` / `LANG/resourceOverrides`) on both, kept after a validation error |

## Public extension points

| Workflow | API / automated evidence | Consumer evidence |
|---|---|---|
| Content-catalog overrides | `Content/ContentCatalogTest.php` | `demo/src/lib/catalog.ts` and `demo/tests/catalog.test.ts` |
| FlexForm mappings | `Content/FlexFormTest.php` | `demo/tests/extensions.test.ts`: the event list pages by the size of its mapped FlexForm and the page of its route |
| DomainPlugin route arguments | `ExtensionPoints/DomainPluginTest.php` | `demo/tests/extensions.test.ts`: the list plugin pages the resource, the detail URL fetches the event of its route |
| DI-tagged page title providers | `ExtensionPoints/PageTitleProviderTest.php` | `demo/tests/extensions.test.ts`: the detail URL titled by the fixture's provider, not the page title |
| RecordSitemap | `ExtensionPoints/RecordSitemapTest.php` | `demo/tests/extensions.test.ts`: the calendar's sitemap index leads to its pages and the events sitemap, each crawled |
| OnlineMediaProvider and VideoPoster | `ExtensionPoints/MediaProviderTest.php`, `ExtensionPoints/DisabledPosterProcessingTest.php` | `demo/tests/extensions.test.ts`: `/media` renders the Dailymotion embed URL of the fixture's provider, local videos their poster |
| Own resources, access checks and cache dependencies | `ExtensionPoints/ThirdPartyResourceTest.php`, `ExtensionPoints/ThirdPartyResourceCacheTest.php`, `ExtensionPoints/ExtbaseRecordsTest.php` | `demo/tests/extensions.test.ts`: the calendar site through its generated client; the members-only event 404 anonymously and shown to a member, hidden/scheduled events 404; with the response cache on, an SQL change stays unseen and a DataHandler save (`ddev edit-record`) refreshes the detail URL, the list and the page embedding the event |
| Link/RichText/ResponsiveImage/Route column processors and OpenAPI typing | `ExtensionPoints/ThirdPartyResourceTest.php`, `ExtensionPoints/SharedResourceTypeTest.php`, `ExtensionPoints/ExtbaseRecordsTest.php` | `demo/tests/extensions.test.ts`: the event's link, rich text, image and detail URL rendered through `demo/src/api/calendar.d.ts`; `demo/tests/catalog.test.ts`: the catalog's own typed processor output (`ModifyOpenApiDocumentEvent`) |
| Embedded categories | `ExtensionPoints/ThirdPartyResourceTest.php` | Demo catalog categories; `demo/tests/extensions.test.ts`: event categories with their parents |
| BeforeUploadLeavesQuarantineEvent | `Form/FormUploadsTest.php` | `matrix-form.browser.ts`: the fixture scanner's rejection is shown on the field's page before any finisher effect |
| FormElementAdapter and FormFinisherAdapter | `Form/FormAdaptersTest.php` | `demo/tests/form.browser.ts`: custom address and CRM result |

## Operations

| Workflow | API / automated evidence | Consumer evidence |
|---|---|---|
| TYPO3 outage and recovery | `demo/tests/demo.test.ts`: real fault proxy, read retries, 503/no-store/Retry-After and recovery | Covered by the demo on both configured HTTP lanes |
| Lost form submission/answer, CORS and partial/unknown outcome | `demo/tests/recovery.browser.ts`, `Tests/Http/concurrency.test.ts`, `Tests/Http/deployment.test.ts` | EN/DE keyboard recovery checks real DB/mail effects; no exactly-once claim |
| Cache freshness after edits, moves and scheduled visibility | `Cache/InvalidationTest.php`, `Cache/ScheduledVisibilityTest.php` | `demo/tests/editor.test.ts` with the response cache on: an SQL change stays unseen until the frontend caches are flushed, a page save refreshes the page and the navigation of every page, a hidden page leaves the navigation and answers `404`; `demo/tests/extensions.test.ts` for an own resource. The website rebuilds from the API on every build |
| Clean installation and static artifact without TYPO3 | `Tests/Deployment/clean-install.sh`, `website.yml` | `website.yml` restores the fixture and builds both bases on 13.4 and 14.3, compares the generated clients, smoke-tests the extracted artifacts with TYPO3 stopped, and its `parity` job requires identical 13.4 and 14.3 builds; the export round trip stays on 14.3 |
| Rollback to a previous frontend artifact | `website/HOSTING.md` rollback per host | `website/scripts/rollback.ts` in `website.yml`: a second build after an editor change, an atomic docroot swap to it and back, every route answering the active build's file after each swap; the drill never touches GitHub Pages |
| Redacted diagnostics and CLI health | `Form/FormDiagnosticsTest.php` (real log writer), `Tests/Http/deployment.test.ts` (unhealthy/reaper/healthy CLI cycle) | Operator-facing proof; frontend rendering is not applicable |
| Contract and performance budgets | `Tests/Http/contract.ts`, `Tests/Http/clients.test.ts`, `Tests/Http/performance.test.ts`, `Performance/PageBudgetTest.php` | Demo type comparison/check/build; website type comparison, recorded responses, accessibility, sampled Lighthouse per pull request and every route weekly |
