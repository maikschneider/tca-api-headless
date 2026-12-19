# Demo

Astro (SSR on Node) rendering pages of TYPO3 through tca-api-headless, typed by
the OpenAPI document of the site. Not part of the extension package.

```bash
# TYPO3 with the fixture sites
ddev init-typo3 && ddev restart
ddev index-search       # fills the index of indexed_search through the frontend
ddev exec vendor/bin/typo3 tca-api:openapi main --output var/http/openapi-main.json
ddev exec vendor/bin/typo3 tca-api:openapi catalog --output var/http/openapi-catalog.json
ddev exec vendor/bin/typo3 tca-api:openapi calendar --output var/http/openapi-calendar.json
ddev exec vendor/bin/typo3 tca-api:openapi grid --output var/http/openapi-grid.json

cd demo
bun install
bun run types:compare   # generated types match the OpenAPI document
bun run check           # astro check
bun run build
TYPO3_BASE_URL=http://tca-api-headless.ddev.site bun run start
```

- `src/lib/api.ts`: one client; every request gets the language's base URL and, only for a visitor with a TYPO3 session, the session cookie. A page is a path lookup plus the composed page; the navigation and the language switcher come from the site's bootstrap (`headless_bootstrap`), the current and active entries from the page's breadcrumbs. The demo serves every language of the main site: connected (`/de`), free without fallback (`/fr`), free with fallback (`/es`) and fallback (`/it`). Navigation entries whose subpages lie beyond the navigation's depth are marked (`has-subpages`).
- `src/components/blocks/index.ts`: one component per content type, typed by `CType`. `tests/pages.test.ts` checks every core menu (`/menus`), the navigation's depth limit and spacers, the language modes, file links and collections (`/file-links`, `/file-collections`).
- `src/lib/grid.ts` and `src/pages/grid/`: the fixture site "grid" on the demo's paths below `/grid`, typed by its own OpenAPI document (`src/api/grid.d.ts`): b13/container elements render the regions the API composed, at any depth (`src/components/GridContent.astro`), also in a workspace preview.
- `src/lib/catalog.ts`: a client of the fixture site "catalog" (`/catalog/`), typed by its own OpenAPI document (`src/api/catalog.d.ts`), narrowing the project content types of the `content_catalog` fixture; `tests/catalog.test.ts` runs it against the site.
- `src/lib/calendar.ts` and `src/pages/calendar/`: the fixture site "calendar" on the demo's paths below `/calendar`, typed by its own OpenAPI document (`src/api/calendar.d.ts`): the own resource `calendar_events` of the `headless_calendar` fixture, embedded by a content type, paged by the list plugin with the page size of its FlexForm and fetched by the detail plugin from the route of the URL, titled by the fixture's page title provider, and the record sitemap at `/calendar/sitemap.xml`. `/media` of the main site shows the custom online media provider and video posters of the `headless_media` fixture. `tests/extensions.test.ts` checks both; to prove an edit refreshes cached responses, it turns on the site's cache for a moment and saves an event with `ddev edit-record` (the DataHandler, as an editor saves it).
- Every page renders per request and is never prerendered. Responses for a visitor with a session are `private, no-store`, others `public, max-age=60`, both `Vary: Cookie`.
- Reads are tried three times in all when TYPO3 doesn't answer or answers `502`, `503` or `504`; when TYPO3 fails, the demo answers `503` with `Retry-After` and `no-store`. The manual's "Client integration" describes these request flows.
- The login itself is TYPO3's (e.g. felogin on the same site). For local tests, `ddev fe-session member` prints a session cookie of the fixture user "member"; set it as `fe_typo_user` for the demo's origin.
- `src/pages/account.astro`, `account/recovery.astro` and `reset-password.astro`: login and logout, the recovery request and the site's password reset page that felogin's recovery mail links to (English only), each posting to TYPO3 from the server for a same-origin browser form. The browser check sets `tca_api_headless.frontendBase` of the site to the demo for its recovery journey only, so the mail links to the demo's reset page; every other check runs without a frontend base.
- `src/pages/[...language]/search.astro`: `/search` and `/de/search`, the results of indexed_search the visitor's groups may see, with highlighted words and result pages. `ddev index-search` renders the search fixture pages in TYPO3's frontend, anonymously and as "member".
- Preview: a visitor with a backend session cookie (`be_typo_user`, e.g. from `ddev be-session admin`) gets the preview of hidden, scheduled and workspace content; if TYPO3 answers `403`, the live page. In production, TYPO3 and the frontend need a common backend cookie domain, see the manual's "Editor preview". `tests/editor.test.ts` walks an editor through a workspace with the site's response cache on: `ddev edit-record --workspace=3` saves a change in the workspace, `ddev view-link` prints the URL of the backend's View button (the demo, with the site's `frontendBase`), the demo previews it while visitors keep the live page, and `ddev publish-workspace` publishes it. It also checks that saving, hiding and flushing caches refresh cached pages.
- `src/lib/form.ts`: the reference renderer of forms (`/contact`, the application form of several pages on `/form-probes`). The browser begins the interaction with TYPO3 directly, so the cached page never holds one; it renders the buttons of the page's `actions`, field errors with focus, moves the focus to the heading of a new page and handles `202`, `409`, `410`, `422`, completion and navigation. The fixture site allows the origin `http://localhost:4321` (forms and CORS). `TYPO3_PUBLIC_URL` sets the TYPO3 URL for the browser when it differs from `TYPO3_BASE_URL`.
- `bun test` renders the built demo against the site, with `FE_SESSION` and `BE_SESSION` set to the cookie values (the part after `=` of `ddev fe-session member` and `ddev be-session admin`) and `TYPO3_BASE_URL` set to the output of `ddev exec printenv DDEV_PRIMARY_URL` where it isn't the default (with HTTPS, also `NODE_EXTRA_CA_CERTS="$(mkcert -CAROOT)/rootCA.pem"`); the checks that change records refuse to run against another TYPO3.
- `bun run browser` walks through the forms in Chromium (Playwright) on `http://localhost:4321` and checks the focus. The browser reaches TYPO3 through `tests/fault-proxy.ts` (`http://localhost:4380`), which a test arms to lose a submission or its answer, or to answer reads `503`. `tests/recovery.browser.ts` checks with it that only the allowed origin can submit (the same demo on `http://denied.localhost:4321` can't), and that a lost submission or answer is recovered with the keyboard, in English and German, while the record and the mail of the contact form exist once (database and Mailpit through `ddev`). `bun test` starts a second demo behind its own fault proxy for the retries of reads.
- `src/pages/[...language]/sitemap.xml.ts`: `/sitemap.xml` and `/de/sitemap.xml` from the XML sitemaps of the API (index and pages, query passed on); the site has no frontend base, so its page URLs become demo URLs like every link. `bun test` follows each index to every listed page and renders it.
