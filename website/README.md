# Static website

Astro builds this product site from two TYPO3 page trees, not from copied page text. Every rendered element carries a proof: the recorded request, the JSON and the generated TypeScript type it came from. `demo/` remains the minimal, request-time reference frontend.

## Design

[PRODUCT.md](PRODUCT.md) holds the product context and [DESIGN.md](DESIGN.md) the design system ("the proof room"): tokens in `src/styles/tokens.css`, components in `src/styles/base.css`, two self-hosted fonts in `src/fonts/`. Both colour schemes follow the system setting. Process inks give each section its colour (`src/lib/inks.ts`: a page takes the ink of its menu position); feature pages carry an inline SVG diagram (`src/components/diagrams/`), and motion is CSS-only and off under reduced motion. `.impeccable/surfaces/` keeps the direction of the page templates for [Impeccable](https://impeccable.style). The home page is the `product` backend layout (regions `hero`, `story`, `features`, `cta`); deep dives inherit `feature` (`intro`, `main`, `specimen`), and indexes use `catalog` (`intro`, `entries`). Other layouts render as articles. Interface strings (proof labels, menu) live in `src/lib/i18n.ts`; everything else is TYPO3 content.

## Showcases

The fixture has 66 emitted routes: product EN/DE (strict) and Kettenblatt EN/DE (free, own elements and order). Colophon and Workshop deliberately have no German translation; their language switch points to the labelled German home, never a fictitious alternate. The fourteen feature pages cover regions, typed content/rich text, navigation/depth, routing/SEO, translations, links, images/media/files, forms, login/search, bootstrap/sitemaps, preview/caching, extension points, production and MCP. Features that need a server (forms, login, search, preview) are explained with request and answer examples and link the reference demo journeys that exercise them; this static site never submits anything. Header links in the `specimen` region place an excerpt of the linked Kettenblatt page, rendered in the workshop's own warm dark scheme.

A rich-text code block that is a single API GET is run at build time. `src/lib/requests.ts` resolves the literal site/language in the command; the response appears beside it, with status, JSON and generated type. Navigation commands render their recorded tree; OpenAPI commands render paths and a grouped schema browser with downloads. Large page/document proofs elide elements/schemas as JSONC, but every proof links to its complete recorded JSON. Recordings and generated downloads stay out of Git. The MCP page's tool call is the exception: every MCP answer is `no-store`, which the build refuses, so its `get_page` call of the colophon is a static code block; record it again when the colophon (page 2004) changes.

The install snippets target 1.0 (`maikschneider/tca-api-headless:^1.0` with `maikschneider/tca-api:^2.5`); until 1.0 is published, use the latest tagged headless release instead. The curl and TypeScript examples use the same endpoints and shapes as `Documentation/`; the frontend uses direct OpenAPI tooling rather than a separate client library. Catalog facts and package ownership checks are in [typo3/catalog-sources.md](typo3/catalog-sources.md).

Generated content images live in fileadmin and arrive through FAL; [assets/prompts.md](assets/prompts.md) and the adjacent sidecars retain their prompts and model. The hero plate is the default social image, and each dive reuses its plate with a social crop; pages without one get a generated card (see [Social cards](#social-cards)). Astro emits responsive AVIF/WebP derivatives and JPEG social output. Kettenblatt is clearly fictional and uses generated photographs, not photos of a real business.

## Restore, edit, export

Use a **dedicated checkout/worktree and DDEV project**, never the extension's regular test instance. `website-restore` drops **every database table** and replaces **all of public/fileadmin**. Both commands refuse any project name other than `tca-api-headless-website`.

From the repository root, with DDEV, Node 26 and Bun on PATH:

```bash
# In a fresh worktree, create this untracked file before ddev start:
printf 'name: tca-api-headless-website\nphp_version: "8.4"\n' > .ddev/config.local.yaml
ddev start
ddev composer update --no-progress --with=typo3/cms-core:^14.3
ddev website-restore
ddev restart
```

Open `/typo3` on the DDEV URL (the local setup account is `admin` / `Passw0rd!`). The Website and Kettenblatt roots have stable IDs 2000 and 3000. Edit content in the backend and upload assets to fileadmin, then:

```bash
ddev website-export
git diff -- website/typo3
git status --short --untracked-files=all -- website/typo3
```

Commit the SQL **and** new files. Site configuration lives in `typo3/sites/`; restore copies it into ignored `config/sites/` directories with the current DDEV URL. Other tracked test sites are not rewritten. The SQL is explicit-column, ordered, one INSERT per row; it includes the fileadmin storage, metadata, references, owner counters and editable DB backend layouts, but no accounts or derived files. Only live, non-deleted rows are exported. Avoid workspaces in this authoring instance. `website-export` is a content snapshot, not a complete TYPO3 database backup.

The SQL is TYPO3 14.3's schema, so `website-export` runs on 14.3 only. `website-restore` also restores it on 13.4 (`--with=typo3/cms-core:^13.4`): it imports `pages.link` into 13.4's `url` and stores unset image dimensions (`NULL` on 14.3) as `0`. Any other schema difference stops the import with the database error.

After adding/removing/translating a page, update the expected per-site/per-language route inventory in `src/lib/config.ts`. Navigation discovers menu pages; explicit path lookups cover the hidden Meta branch. The build checks the inventory, unexpected menu pages, hidden/untranslated omissions, duplicate output paths, a depth boundary and every CType. Free-mode pages without an actual translation are deliberately **not** emitted as alternates, even where a direct API show falls back.

## Generate, check, build

```bash
mkdir -p var/website
ddev exec vendor/bin/typo3 tca-api:openapi website --output var/website/website.json
ddev exec vendor/bin/typo3 tca-api:openapi kettenblatt --output var/website/kettenblatt.json
cd website
bun install --frozen-lockfile
bun run types:compare
bun run check
bun test tests/unit
export TYPO3_BASE_URL="$(ddev exec printenv DDEV_PRIMARY_URL)"
# For an HTTPS DDEV URL, trust its mkcert CA:
export NODE_EXTRA_CA_CERTS="$(mkcert -CAROOT)/rootCA.pem"
bun run build
```

After an intentional API contract change run `bun run types`, review both generated declarations, then compare again. Direct `openapi-typescript` generates separate product/specimen types because only the latter includes the `menu_subpages` fallback contract. Downloadable documents and declarations come from that same run.

| Variable | Default | Meaning |
| --- | --- | --- |
| `TYPO3_BASE_URL` | `http://tca-api-headless-website.ddev.site` | Origin of the dedicated content instance |
| `WEBSITE_SITE` | `https://maikschneider.github.io` | Public origin, used for absolute SEO URLs |
| `WEBSITE_BASE` | `/tca-api-headless/` | Static deployment base; `/` also supported |
| `WEBSITE_API` | live | `replay` uses the ignored recordings/files from the last live build |
| `WEBSITE_DIST` | `dist` | Directory served/tested by the static-only smoke server |
| `CHROMIUM_PATH` | Playwright's Chromium | Optional installed browser executable for local smoke |

`build` records requests keyed by site, language, method and full URL in `.cache/api/`. Only display copies replace the source host; element proofs retain an exact JSON pointer into the recorded response, and the page proof collapses the regions whose elements have their own. The build localizes content/download/processed-image URLs, rewrites page links through the emitted route manifest and fails on an unknown internal target. Images are then imported locally and optimized by `astro:assets` (AVIF/WebP, responsive sizes). FileProcessor does not supply image dimensions for textmedia assets, so local imports supply intrinsic dimensions. Content images are generated photographs/plates; prompts and provenance are in `assets/`.

### Search

After `astro build`, `scripts/search.ts` indexes the build with [Pagefind](https://pagefind.app) into `dist/pagefind/` (one index per `<html lang>`, so English pages find English pages and German pages German ones) and bundles the dialog module `src/search/dialog.ts` into `dist/search.js`. Only pages whose robots meta allows indexing mark their `<main>` with `data-pagefind-body`; noindex pages and the 404 page stay out, and the static site holds no member-only pages. Every indexed page carries a `site` filter, so product and Kettenblatt results stay apart; proofs and diagrams are excluded from the text. The page itself loads no search code: the masthead button (shown only where scripting runs), `/` or Ctrl/⌘ K open a native modal `<dialog>`, and only then the inline script imports `search.js`, which loads Pagefind and its index fragments. No TYPO3 or other backend is involved at runtime.

### Social cards

A page with an editorial social image (`og_image`) always shares that image. Only a page without one gets a generated card at `cards/<route>.png`, a 1200 × 630 PNG rendered during `astro build` by `src/pages/cards/[...card].png.ts`. `src/lib/cards.ts` sets the page's localized `og:title` in Schibsted Grotesk 820 on the light paper, with the masthead's colour strip, the registration mark and a rule in the page's ink; Kettenblatt cards use its workshop palette, the uppercase 850 heading and the "fictional specimen" label. Colours are read from the tokens in `DESIGN.md`. The glyphs come from the same WOFF2 files the site serves (decompressed with wawoff2, shaped with fontkit) and are drawn as outlines that sharp rasterizes, so no system font is involved and the same content gives the same bytes on every build (the `parity` job compares them). A title takes the largest size from 120 to 64 px that fits three lines; only a word too long at 64 px breaks inside, and a longer title ends in an ellipsis. A character neither font covers fails the build. `og:image` and `twitter:image` (`summary_large_image`) carry the same absolute URL of the page's language.

Both fonts are under the [SIL Open Font License 1.1](https://openfontlicense.org) (Schibsted Grotesk © The Schibsted Grotesk Project Authors, Fragment Mono © The Fragment-Mono Project Authors; the license is named in each font file and they allow embedding). The OFL places no restriction on images made with the fonts, so the cards need no notice. They contain no other artwork.

## Prove a standalone artifact

```bash
# Still in website/, build the root deployment and pack it including .nojekyll:
WEBSITE_BASE=/ bun run build
tar -czf ../var/website/root.tar.gz -C dist .
WEBSITE_BASE=/tca-api-headless/ bun run build
tar -czf ../var/website/website-dist.tar.gz -C dist .
ddev stop
mkdir -p ../var/website/root ../var/website/project
tar -xzf ../var/website/root.tar.gz -C ../var/website/root
tar -xzf ../var/website/website-dist.tar.gz -C ../var/website/project
bunx playwright install chromium
WEBSITE_DIST=../var/website/root WEBSITE_BASE=/ bun run smoke
WEBSITE_DIST=../var/website/project WEBSITE_BASE=/tca-api-headless/ bun run smoke
```

Smoke opens **every** route in both languages with JS disabled, follows internal links/downloads, checks every image/srcset and SEO image URL (including that each generated card is a 1200 × 630 PNG at the route's card path and that cards exist exactly for the pages that use them), language-switch UID identity, proof panels, contracts, custom 404 and `.nojekyll`. The same run checks one page per template with axe (WCAG 2.2 AA, both colour schemes, all proofs open), keyboard focus, the copy control, and clicks every menu entry from 320 to 1024 px (Escape closes the mobile menu). With JS, `search.spec.ts` checks that no search code loads before the dialog opens, that results of each site and language link only pages of that site and language, that each index holds exactly the indexable pages, the keyboard (button, `/`, Ctrl+K, Escape, focus return) and axe on the open dialog. It must pass with TYPO3 stopped. To inspect the extracted project build, `WEBSITE_DIST=../var/website/project bun run serve` serves it at `http://127.0.0.1:4400/tca-api-headless/`, gzipped like a static host.

On the project build, `bun run budget` checks the home page weight (HTML ≤ 60 KB and JS ≤ 5 KB gzipped, at most two font files ≤ 120 KB), and `bun run lighthouse` runs Lighthouse mobile five times on `/`, `/de/`, `/features/regions/` and `/contract/` and asserts ≥ 95 in every category, CLS ≤ 0.01, LCP ≤ 2 s and TBT ≤ 50 ms, see the flake policy below (set `CHROME_PATH` to a Chromium). `bunx impeccable@4.11.1 detect ../var/website/project` runs the design detector; CI reports its findings without failing.

The Actions workflow restores a fresh instance on TYPO3 13.4 and 14.3. On both it compares the generated declarations, builds and smoke-tests both bases and uploads the project build as `website-dist-<version>` (`website-dist.tar.gz`); the `parity` job requires both builds to be identical. On 14.3 it also verifies two restore/export round trips (tracked **and new** files) and the rollback drill below. Extract the artifact into a static host's document root configured for the chosen base and `404.html`; no Node/PHP backend is needed. On every push to `main` and manual run on `main` (not on the weekly schedule), the `deploy` job publishes the tested 14.3 `/tca-api-headless/` build to GitHub Pages: <https://maikschneider.github.io/tca-api-headless/>. [HOSTING.md](HOSTING.md) describes the setup, rollback and the other publishing options.

### Lighthouse on every route

Pull requests only measure the four-URL sample above. `bun run lighthouse:sweep` measures every route of the build's `routes.json` (both sites, EN and DE) plus `404.html`, with the runs and budgets of `lighthouserc.json`. Noindex pages are explicit exceptions in `scripts/lighthouse-sweep.ts`: only their SEO category is waived, and the sweep fails if a listed page is indexable or a route is noindex without being listed. `LIGHTHOUSE_SHARD=2/4` measures every fourth URL; reports land in `../var/website/lighthouse-sweep/<shard>/`.

```bash
WEBSITE_DIST=../var/website/project WEBSITE_BASE=/tca-api-headless/ LIGHTHOUSE_SHARD=1/4 bun run lighthouse:sweep
```

CI runs the sweep in four shards on the tested 14.3 project build every Monday and on every manual run of the Website workflow, instead of the sample; run it manually on the release commit before a release. The sweep does not gate the deployment of a manual run on `main`. A failure only shows as a red run. Flake policy: each URL runs five times. The categories, CLS and LCP are asserted on the median run, TBT on the lowest of the five values (`optimistic`). TBT noise is Lighthouse's own: its DevTools instrumentation adds an unattributable task of 1–32 ms to every fresh renderer before the page is parsed, which the simulated throttling scales by four. That noise only ever adds time, while a real long task of the page shows up in every run, so the minimum still fails a regression. On 603 measured runs the median of five would turn about every second sweep red, the minimum one in 200. The cargo pages, which failed most often, needed no fix: their own longest main-thread task on CI is 6.5–8.3 ms (at most 33 ms simulated). A red shard is rerun once (`gh run rerun <run id> --failed` reuses the build); if the same URL fails the same assertion again, it is a regression to fix, not to rerun, and budgets are never relaxed per page.

## Rollback drill

`bun run rollback <previous> <next>` serves a docroot symlink with the static server, points it at the extracted `<previous>` build, swaps it atomically to `<next>` and back, and after every swap checks that each route of either build answers as in the active one (its file, or `404`). It fails if both builds have the same pages. CI builds `<next>` after an editor change (`ddev edit-record tt_content 2000 header This page is the next release.`) and drills with the tested project build; the drill and the `<next>` build stay off GitHub Pages.

```bash
# On 14.3, with var/website/project extracted as above. website-restore at the
# end resets the instance to the fixture, so the chain exports unsaved edits first:
ddev start
ddev website-export \
    && ddev edit-record tt_content 2000 header This page is the next release. \
    && WEBSITE_BASE=/tca-api-headless/ bun run build \
    && mkdir -p ../var/website/next && cp -r dist/. ../var/website/next/ \
    && ddev website-restore \
    && WEBSITE_BASE=/tca-api-headless/ bun run rollback ../var/website/project ../var/website/next
```

`website/` is excluded from Composer dist and from TER packages built with `TYPO3_EXCLUDE_FROM_PACKAGING` pointing to this repository's `packaging_exclude.php`, not from source checkouts. Tailor does not discover that custom file automatically. The existing demo can be checked independently with `cd demo && bun install && bun run check && bun run build`.

### Dependency verification

Development and CI resolve released TCA API packages from Packagist (`^2.5`), without a VCS override or branch alias. CI logs the resolved version and source/dist references on both supported TYPO3 lines. To reproduce a run, pin the exact versions from its logs with Composer's `--with` options.
