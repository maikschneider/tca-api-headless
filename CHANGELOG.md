# Changelog

All notable changes to this project are documented in this file. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Forms of EXT:form through the API (opt-in per site with `tca_api_headless.forms.enabled`): `GET /_api/headless_forms/{uid}` begins an interaction with a form content element, `POST /_api/headless_forms` submits or resumes it. EXT:form's own runtime validates and runs the finishers. Single-page forms with Text, Email, Textarea, SingleSelect, Fieldset, GridRow, GridColumn and Honeypot, and the finishers SaveToDatabase, EmailToReceiver, EmailToSender, Confirmation and Redirect; other forms answer 501. Retries with the same `requestId` get the stored answer, a second request while finishers run gets `202 processing`, and the command `tca-api-headless:forms:clean-up` ends abandoned runs and deletes expired interactions. No exactly-once guarantee. JSON only, from the site's origin or `tca_api_headless.forms.allowedOrigins`, never cached. The OpenAPI document types elements and answers as closed unions; the demo renders a contact form.

### Docs

- Static product website in `website/` with its own design system (process-ink colours, drawn diagrams, quiet motion), bilingual feature proofs, an extension catalog and a fictional specimen site, built from a dedicated TYPO3 content fixture (not part of the extension package).
- Publishing options for the website (GitHub Pages, custom domain, other static hosts) in `website/HOSTING.md`.
- The website is published on GitHub Pages at https://maikschneider.github.io/tca-api-headless/ on every push to `main`.

### Added

- Site set `maikschneider/tca-api-headless` with the settings `tca_api_headless.enabled`, `regions`, `navigation.depth` and `fallbackCTypes`.
- TCA API resources `headless_pages` and `headless_navigation` (`show`) and `headless_content` (no endpoint of its own). They are served only on sites with the site set, and only for pages of the requesting site.
- `GET /_api/headless_pages?path=…` looks up the page the frontend serves at a path in the request language and returns its `uid`, or an empty collection. A request without `path` answers with 400; pages are never listed.
- `bodytext` of content elements is structured by `CType` and typed in the OpenAPI document: Portable Text for text and text & media, list items for bullets, rows for tables. Links in rich text are absolute and follow the request language.
- `headless_content` sends `bullets_type`, `table_caption` and `table_header_position`.
- `headless_pages` delivers the page's content elements as `regions`, named by the backend layout's column identifiers (also inherited from a parent page) or the `regions` site setting, and typed in the OpenAPI document. Content types listed in `fallbackCTypes` are sent with `uid`, `CType` and `header`.
- Login-protected pages and content elements are delivered to the members of their frontend user groups, also when a translation restricts its own groups. Pages below a hidden or scheduled page that extends to subpages are not delivered.
- `headless_pages` sends the EXT:seo fields, `og_image` with an absolute URL, and a typed `meta` object with `robots`, an absolute `canonical` URL in the request language and a schema.org `WebPage`. Requires EXT:seo (`typo3/cms-seo`).
- `headless_navigation` sends a page with its absolute `url`, its `doktype` and its subpages as `children`, down to `navigation.depth` levels and typed recursively in the OpenAPI document. Subpages follow the frontend menu rules: hidden in menus, scheduled, unavailable in the request language, login-protected for other groups and other sites' page trees are left out.
- The OpenAPI document types the path lookup (required `path` parameter, at most one `HeadlessPagesLookup`) and requires `meta` and `regions` on a page. The extension only extends resources the site serves: without `headless_content`, pages have no `regions`.
- Documentation chapter "Contract" on the OpenAPI document and generated client types, and an Astro demo in `demo/` (not part of the package).
- Free-mode translations: in a site language with `fallbackType: free`, `regions` hold the content elements of the request language (and of all languages) in their own order instead of translations of the default language. A page without a translation has the content of the default language.
- Links carry `target` and `title` (`null` when not set) next to the absolute `href`: link annotations in Portable Text and the link columns `canonical_link` and the new `header_link` of content elements, typed as `HeadlessLink` in the OpenAPI document.
- `GET /_api/headless_navigation/{uid}?depth=…` requests a number of navigation levels, capped to the new site setting `navigation.maxDepth` (default 5). Without it, `navigation.depth` applies; a depth that is not a positive integer answers with 400.
- `headless_pages` sends a typed `breadcrumbs` trail from the site root down to the page (`uid`, `title`, `nav_title`, absolute `url`, `doktype`) in the request language. Pages hidden in menus stay in the trail; hidden, scheduled, login-protected for other groups and untranslated pages as well as folders and spacers are left out. Built from the rootline the page request reads anyway.
- `headless_pages` sends its typed `languages`: the page in every site language for a language switcher (`languageId`, `locale`, `hreflang`, `title`, absolute `url`, `available`, `active`). A version is available where the frontend serves the page, by the language's `fallbackType` and the page's translation settings; an unavailable one has no `url`. `meta.alternates` holds the hreflang alternates with `x-default` as the frontend renders them with EXT:seo.
- Content types `html` (`bodytext` as entered, typed as `HeadlessHtml`), `textpic` (Portable Text and `image`) and `shortcut`: its `records` are the referenced content elements, read like region content (request language, visibility, frontend user groups, a page the visitor may access in the request language and through its parent pages, catalog and fallback types), at most three shortcut levels deep and without cycles. All content types send the appearance fields `layout`, `frame_class`, `space_before_class` and `space_after_class`, and the types whose form has them `header_layout`, `header_position` and `subheader`. A site that listed `html` or `shortcut` in `fallbackCTypes` now gets them with all their fields.
- Shortcut pages send their typed `shortcut` target (`uid`, absolute `url` in the request language), resolved like the frontend for every shortcut mode, or `null` when the site doesn't deliver the target. Mount points stay unsupported.
- With EXT:redirects installed (suggested), the path lookup answers a redirected path with an empty collection carrying the typed `redirect` (absolute `url`, `statusCode`) the frontend would send; a redirect wins over a page at the same path. Without EXT:redirects nothing changes.
- Site setting `tca_api_headless.frontendBase` for a frontend on another host than TYPO3: page URLs in navigation, breadcrumbs, languages, shortcut targets, `meta` (canonical, schema.org URL, hreflang alternates), page links in link columns and Portable Text and redirect targets use it instead of the site base, keeping their path below it. Root-relative links get its host; file and image URLs stay on TYPO3. Unset, nothing changes.
