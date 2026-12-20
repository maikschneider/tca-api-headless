# Documentation rewrite: outline

Temporary file for review. It is deleted when the pages are written.

## Goal

An integrator who sets up a headless TYPO3 project finds the next step in under a minute: install → configure → connect the frontend → go live. Frontend developers get their own chapter (contract, routing, sessions, static builds), but it is not the entry point.

Today: 17 pages, 30,607 words, one 7,900-word Resources page, one 5,500-word Forms page, and about 4,000 words of test and proof narration (readiness matrix, CI checks, query counts, measurements). Target: 28 shorter pages, about 16,500 words (−46 %), with no page over 1,600 words.

## Style rules

- Second person, short sentences, one task per page. The title says the task ("Run the frontend on another host"), not the topic.
- Code first, then the explanation: config snippet or request, then the response, then 1–3 sentences on what matters.
- Say once, in the Introduction, that the API behaves like the TYPO3 frontend (restrictions, languages, fallbacks, user groups). After that, document only what differs, plus the configuration. Don't list every edge case the frontend handles the same way.
- No test, CI, fixture or proof narration ("CI proves", "the demo checks", query counts per step, measured timings). Tests are the proof. The docs say what happens.
- Mention TYPO3 13.4 vs. 14.3 only where they differ, inline as `..  versionchanged`-style notes or a single sentence. Collect all differences once in Known problems.
- Every response example is shortened to the fields the section explains.
- Error codes and edge-case answers go in reference tables (status → meaning → what the frontend does), not prose.
- No issue numbers, scope decisions or release-gate language in rendered docs.

## Page tree

| # | Page | Goal (one sentence) | Audience | Key sections | Words | Replaces |
|---|---|---|---|---|---|---|
| 1 | `Index` | Show what the extension does and where to start. | all | 3-sentence pitch; cards grouped as *Set up*, *Features*, *Frontend*, *Production*, *Extend*, *Reference* | 150 | Index |
| 2 | `Introduction/Index` | Explain what you get and what you don't. | integrator | What it delivers (endpoint table: resource → purpose → needs package); builds on TCA API; "behaves like the frontend" rule; what it never does (no TypoScript, no plugin/Fluid rendering); versioning and support (5 lines) | 350 | Introduction, Readiness › Ownership and compatibility (condensed), Extension points › stability (one line) |
| 3 | `Installation/Index` | Install the extension and get the first JSON page. | integrator | Requirements; `composer require`; site set; `extension:setup` + `cache:flush`; first `curl` of a page by path; optional packages table (form, felogin, indexed_search, redirects, b13/container: what each enables); `allowedResources` note | 400 | Installation, Deployment › Clean installation |
| 4 | `QuickStart/Index` | Render your first TYPO3 page in a frontend. | integrator | 5 steps: enable site set → map regions → look up a path → fetch the page → render regions (Astro snippet), generate types; links to the next pages | 500 | new (pieces of Clients › Routing, Contract › Generated types) |
| 5 | `Configuration/Index` | Look up every site setting. | integrator | All 26 settings as a grouped `confval` reference (General, Content, Navigation, Bootstrap, Images and files, Cache, Forms, Login, Search, Sitemap, Page title), 1–3 sentences each, linking to the task page | 1,000 | Configuration › settings list |
| 6 | `Configuration/Regions` | Map backend layout columns to regions and choose content types. | integrator | `regions` and backend layout identifiers; `contentTypes` vs. `fallbackCTypes`; page fields sent and how to add one (TCA API override) | 400 | Configuration (regions, contentTypes, fallbackCTypes), Resources › Regions, Page properties |
| 7 | `Configuration/FrontendHost` | Run the frontend on another host than TYPO3. | integrator | `frontendBase`; `files.baseUrl` (CDN); URL rules for site bases with/without host or scheme; backend "View" button; reverse-proxy note → Deployment | 400 | Configuration › frontendBase, files.baseUrl, URLs; Preview › Backend "View" |
| 8 | `Configuration/Caching` | Turn on the response cache and know when it refreshes. | integrator | `cache.enabled`; what is cached and per what; what flushes on edit; what expires on start/end time; what is never cached; what needs a manual flush | 350 | Configuration › Caching (cut to a table) |
| 9 | `Endpoints/Pages` | Know what a page response contains. | integrator, frontend dev | `GET headless_pages/{uid}` (shortened example); page by path; redirects; error pages; link and shortcut targets; SEO and `meta`; languages and breadcrumbs; login-protected pages | 1,000 | Resources › Pages (all subsections) |
| 10 | `Endpoints/Content` | Know how each content type is delivered. | integrator, frontend dev | Catalog table (CType → fields); rich text as Portable Text; images and `<picture>` example; video/audio/online media; links; menus table; file links; shortcuts; containers; FlexForm values (short, details → Extending); categories | 1,500 | Resources › Content, Images, Media, Bodytext, Links, Menus, File links, Shortcuts, Containers, Categories |
| 11 | `Endpoints/Navigation` | Build menus and load site data once. | integrator, frontend dev | `headless_navigation` with `depth`/`current`; spacers; `hasSubpages`; `headless_bootstrap` with its two settings | 600 | Resources › Navigation, Bootstrap |
| 12 | `Endpoints/Sitemaps` | Serve `sitemap.xml` and feed static builds. | integrator | JSON/XML requests; which pages are listed (EXT:seo settings); serving `sitemap.xml` from the frontend (snippet); `itemsPerPage` | 400 | Sitemap (record sitemaps → Extending) |
| 13 | `Forms/Index` | Enable EXT:form forms on a headless site. | integrator | Setup steps (sodium, site sets, setting, origins, cron, health); supported elements and finishers (one table); TYPO3 13 vs. 14 TypoScript note with the `AfterFormDefinitionLoadedEvent` example; uploads setup (quarantine folder, limits); editor preview; what answers `501` | 600 | Forms › intro, Setup, TypoScript, Supported forms, Uploads (setup part), Preview, Limits |
| 14 | `Forms/Fields` | Know the value and options of each form element. | frontend dev | Table per element (value shape, extra properties); dates; passwords (stay on the server, one paragraph); rich text labels; content elements; uploads (multipart); finisher results | 900 | Forms › Fields, Rich text, Content elements, Passwords, Uploads, Finishers |
| 15 | `Forms/Protocol` | Implement the form flow in a frontend. | frontend dev | Begin → submit → next/back → summary → completed (sequence + one request/response pair); `values` shape; answers table (status → meaning → client action); retries and resume with `requestId`; variants and conditions (what the client sees, what answers `501`) | 1,100 | Forms › Interactions, Steps, Summary page, Variants, Values, Answers, Retries |
| 16 | `Login/Index` | Let frontend users log in, log out and reset their password. | integrator | Setup; same-origin requirement; session endpoints; recovery and reset; minimal TS client; limits | 500 | Login |
| 17 | `Search/Index` | Add search results from indexed_search. | integrator | Setup (filling the index needs a TYPO3 frontend render); request parameters; response; access and languages in 3 bullets | 400 | Search |
| 18 | `Preview/Index` | Let editors preview hidden, scheduled and workspace content. | integrator | Header + cookie; who may preview; frontend setup (cookie domain, fallback on `403`); `previewState` | 350 | Preview (View button → FrontendHost) |
| 19 | `Frontend/Index` | Wire a frontend to the API. | frontend dev | Rendering modes (static, server, browser); routing recipe with the `resolve()` snippet; errors table | 600 | Clients › Rendering modes, Routing, Errors |
| 20 | `Frontend/Contract` | Generate and trust TypeScript types. | frontend dev | OpenAPI per site; CLI export; `tca-api-client generate/compare`; schema names table (trimmed) | 400 | Contract (without Contract checks) |
| 21 | `Frontend/Sessions` | Forward sessions and keep private answers private. | frontend dev | Cookies to forward; preview header; cache headers of your own responses; read retries; never retry writes blindly | 400 | Clients › Sessions and preview, Caching, Retries; Contract › Login-protected pages |
| 22 | `Frontend/StaticBuilds` | Build a static site without leaking private data. | frontend dev | Fetch anonymously; refuse private answers (`assertPublic` snippet); forms in static pages | 300 | Clients › Static builds |
| 23 | `Deployment/Index` | Go live behind a reverse proxy. | integrator, ops | Checklist; reverse proxy (+ `nginx.conf`); origins/CORS/cookies; shared caches table; shared response cache backend; cron clean-up; health command (options table); mail; logging; rate limits; what costs queries (5 lines) | 1,000 | Deployment (minus Clean installation), Performance (condensed to 5 lines) |
| 24 | `Extending/Index` | See what other extensions can plug in and what stays stable. | extension dev | Extension point table (unchanged list); stability and deprecation policy | 350 | Extension points › list, Stability and deprecation |
| 25 | `Extending/ContentTypes` | Add your own content types to the catalog. | extension dev | Catalog override; site setting; FlexForm mappings; OpenAPI typing of own processors | 450 | Resources › Project content types, FlexForm values; Extension points › OpenAPI typing |
| 26 | `Extending/Records` | Deliver the records of your extension (list, detail, URL, sitemap). | extension dev | One resource definition; `RouteProcessor`; placement and domain plugins; page title providers; list → detail flow; record sitemaps; column processors table | 1,000 | Extbase records, Extension points › Own resources, Domain plugins, Page title providers, Column processors; Sitemap › Record sitemaps |
| 27 | `Extending/MediaAndForms` | Add online media, video posters, form adapters and an upload scanner. | extension dev | `OnlineMediaProvider`, `VideoPoster`; `FormElementAdapter`, `FormFinisherAdapter` (one example each); `BeforeUploadLeavesQuarantineEvent` | 600 | Extension points › Online media, Upload scan; Forms › Custom elements, validators and finishers |
| 28 | `KnownProblems/Index` | Know the limits before you plan. | integrator | TYPO3 13.4 vs. 14.3 differences (table); not supported (mount points, cross-origin sessions, exactly-once submissions, simulated time/groups, registration…); open upstream issue (inline sorting, tca-api#360) | 450 | Readiness › Known limits, all "Limits/Limitations" sections, scattered core-difference notes |

Total target: about 16,500 words.

## README target (≤ 40 lines)

1. One sentence: what it is, built on TCA API.
2. Requirements: TYPO3 13.4/14.3, PHP 8.2+, TCA API ^2.5, EXT:seo.
3. Install in 3 steps: `composer require`, add the site set, `curl` the first page.
4. Links: documentation on docs.typo3.org, demo/, website/, changelog, license.

No feature list, no versioning note, no readiness paragraph: those live in the docs. `composer.json` `support.docs` moves from the GitHub tree to docs.typo3.org.

## What moves out of the rendered docs

| Content | Words | New home |
|---|---|---|
| Readiness: evidence matrix (page, form, extension-point and operational rows) | ~2,000 | `Tests/README.md` as a contributor coverage map (proposal; see question 1) |
| Readiness: scope decisions with issue numbers | ~450 | dropped (the issues are the record) |
| Readiness: release-gate text | ~300 | dropped |
| Performance: fixture, measurement tables, before/after, how to run | ~800 | dropped from docs; the tests print the numbers; 5 lines on costs stay in Deployment (see question 2) |
| Contract › Contract checks, Clients › Checks, CI mentions in Deployment, Forms, Extbase records | ~500 | dropped |
| Per-feature query costs ("costs about one query") | ~300 | dropped |
| "Upgrading to 1.0" (CHANGELOG, README, Index, Extension points) | — | dropped; the TYPO3 14 forms TypoScript change stays a regular `[Unreleased]` Changed entry |
| "After updating from 0.1.0, flush …" | — | dropped |

## Mapping: old page → new home

| Old page (words) | New home |
|---|---|
| Index (364) | Index |
| Introduction (248) | Introduction |
| Installation (152) | Installation |
| Configuration (2,003) | Configuration/Index (reference), Regions, FrontendHost, Caching |
| Resources (7,877) | Endpoints/Pages, Endpoints/Content, Endpoints/Navigation; page fields → Configuration/Regions; project types and FlexForm → Extending/ContentTypes |
| Contract (1,069) | Frontend/Contract; login-protected pages → Frontend/Sessions; contract checks dropped |
| Clients (1,400) | Frontend/Index, Frontend/Sessions, Frontend/StaticBuilds; checks dropped |
| Forms (5,531) | Forms/Index, Forms/Fields, Forms/Protocol; adapters → Extending/MediaAndForms; limits → Known problems |
| Login (937) | Login; limits → Known problems |
| Search (780) | Search; limits → Known problems |
| Sitemap (834) | Endpoints/Sitemaps; record sitemaps → Extending/Records |
| Preview (520) | Preview; backend "View" → Configuration/FrontendHost |
| Deployment (1,769) | Deployment; clean installation → Installation |
| Performance (816) | 5 lines in Deployment, rest out (question 2) |
| Readiness (3,025) | Known limits → Known problems; ownership/compatibility → Introduction; matrix → `Tests/README.md` (question 1); scope decisions dropped |
| Extension points (2,422) | Extending/Index, ContentTypes, Records, MediaAndForms |
| Extbase records (860) | Extending/Records |

Coverage check for phase 2: every setting in `Configuration/Sets/TcaApiHeadless/settings.definitions.yaml` (26 today), every resource in `Configuration/TcaApi/` (11), both CLI commands and every extension point in the current list stays documented. Anything dropped on purpose is listed in the PR body. The pages move, so old docs.typo3.org URLs below `Resources/`, `Clients/`, `Contract/`, `Readiness/`, `Performance/`, `ExtensionPoints/` and `ExtbaseRecords/` will 404. That is acceptable before 1.0.0. Nothing outside the repo links into those anchors (checked in tca-api's docs). The website only links to the `Documentation/` root.

## Questions for Maik

1. **Readiness matrix:** move the evidence tables to `Tests/README.md` as a contributor coverage map (recommended), or delete them with the 1.0 gate?
2. **Performance numbers:** keep only the short "what costs queries" note in Deployment (recommended), or keep the measured tables somewhere (for example `Tests/Http/README.md`)?
3. **Quick start page:** keep it as a separate tutorial (recommended, it is the integrator path), or fold it into Installation?
