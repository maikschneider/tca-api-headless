# Changelog

All notable changes to this project are documented in this file. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- Site-specific content catalog: the new site setting `tca_api_headless.contentTypes` lists the content types of `headless_content` a site delivers with their columns; the site's OpenAPI document describes only these (`HeadlessContentRead` and its `CType` discriminator), so two sites can publish different types from one catalog. Projects add their own content types with a TCA API override of `headless_content` (`recordTypes.include` and explicit `columns` with processors, embedded relations and inline child records). A listed type outside the catalog makes page requests and the OpenAPI document fail. `fallbackCTypes` may now also list catalog types the site doesn't deliver with their columns.
- Documentation chapter "Extension points": the public extension points for other extensions (content catalog, own TCA API resources on headless sites, the column processors, OpenAPI typing), the stability promise from 1.0.0 on and the deprecation policy. All other PHP classes are marked `@internal`. Records of an own resource embedded in a catalog type are typed like the resource's own schema, including processed columns, and a cached page expires when a record of an embedded table starts or ends.
- Column processor `RichTextProcessor`: any rich text column as Portable Text, typed as `PortableText` (also where its records are embedded), with links resolved like `LinkProcessor`.

### Changed

- **Breaking:** A page delivers the content types of `tca_api_headless.contentTypes` (default: the ten built-in types) instead of every type of the `headless_content` catalog. Content types added to the catalog by an override are left out, and their schemas missing from the OpenAPI document, until a site lists them.

## [0.2.0] - 2026-12-09

### Changed

- **Breaking:** `headless_pages`, the path lookup, `headless_navigation` and forms are delivered only in languages where the frontend serves the requested page, matching `languages[].available`. An untranslated page in a `free` language without fallbacks, a page hidden when not translated, and a page hidden in the default language now answer with `404 Not Found` (the lookup with an empty collection) instead of the content of the default language.
- **Breaking:** Shortcut pages send `target` (schema `HeadlessPagesTarget`) instead of `shortcut` (`HeadlessPagesShortcut`), and so do link pages: where the frontend leads, resolved through chains of shortcuts and links like the frontend, as `{uid, url}`, or `null`. External links, and pages of other sites (previously `null`), have `uid: null` and their absolute URL, but no content. Navigation entries of link pages and shortcuts carry the same `target` (`HeadlessNavigationTarget`), resolved for the whole tree at once; `url` stays the page's own URL.

### Fixed

- Page URLs of a site or language base without host (`base: /`) were root-relative paths in navigation, breadcrumbs, languages, shortcut targets and `meta` (canonical, schema.org URL, hreflang alternates). Every page, link and redirect URL is now absolute: whatever TYPO3 leaves without scheme or host gets the ones of the API request, and with `frontendBase` a URL below the site base moves to it. Responses of a site whose base has no host are no longer cached, as their URLs depend on the request host; such sites with `cache.enabled` should flush the response cache after updating.

## [0.1.0] - 2026-12-08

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
- Response caching, opt-in per site with the new site setting `cache.enabled` (default `false`): composed pages, path lookups (per `path`) and navigation trees (per `depth`) are stored in TCA API's response cache, flushed by backend edits of the records and redirects they depend on, and expired when one of them starts or ends.
- `headless_pages` sends a typed `breadcrumbs` trail from the site root down to the page (`uid`, `title`, `nav_title`, absolute `url`, `doktype`) in the request language. Pages hidden in menus stay in the trail; hidden, scheduled, login-protected for other groups and untranslated pages as well as folders and spacers are left out. Built from the rootline the page request reads anyway.
- `headless_pages` sends its typed `languages`: the page in every site language for a language switcher (`languageId`, `locale`, `hreflang`, `title`, absolute `url`, `available`, `active`). A version is available where the frontend serves the page, by the language's `fallbackType` and the page's translation settings; an unavailable one has no `url`. `meta.alternates` holds the hreflang alternates with `x-default` as the frontend renders them with EXT:seo.
- Content types `html` (`bodytext` as entered, typed as `HeadlessHtml`), `textpic` (Portable Text and `image`) and `shortcut`: its `records` are the referenced content elements, read like region content (request language, visibility, frontend user groups, a page the visitor may access in the request language and through its parent pages, catalog and fallback types), at most three shortcut levels deep and without cycles. All content types send the appearance fields `layout`, `frame_class`, `space_before_class` and `space_after_class`, and the types whose form has them `header_layout`, `header_position` and `subheader`. A site that listed `html` or `shortcut` in `fallbackCTypes` now gets them with all their fields.
- Shortcut pages send their typed `shortcut` target (`uid`, absolute `url` in the request language), resolved like the frontend for every shortcut mode, or `null` when the site doesn't deliver the target. Mount points stay unsupported.
- With EXT:redirects installed (suggested), the path lookup answers a redirected path with an empty collection carrying the typed `redirect` (absolute `url`, `statusCode`) the frontend would send; a redirect wins over a page at the same path. Without EXT:redirects nothing changes.
- Site setting `tca_api_headless.frontendBase` for a frontend on another host than TYPO3: page URLs in navigation, breadcrumbs, languages, shortcut targets, `meta` (canonical, schema.org URL, hreflang alternates), page links in link columns and Portable Text and redirect targets use it instead of the site base, keeping their path below it. Root-relative links get its host; file and image URLs stay on TYPO3. Unset, nothing changes.
- Editor preview: with the header `X-TCA-API-Preview: 1` and an administrator's backend session (other backend users get 403), `headless_pages` (page, path lookup, breadcrumbs) and `headless_navigation` show hidden and scheduled pages, the regions of `headless_pages` hidden and scheduled content elements, and, in both, the versions of the editor's workspace, like TYPO3's frontend preview, with `previewState` on pages, navigation entries and content elements. Live responses are unchanged. With `frontendBase` set, the backend's "View" button opens pages on the frontend base, in a workspace too.
- Forms of EXT:form through the API (opt-in per site with `tca_api_headless.forms.enabled`): `GET /_api/headless_forms/{uid}` begins an interaction with a form content element, `POST /_api/headless_forms` submits or resumes it. EXT:form's own runtime validates and runs the finishers. Single-page forms with Text, Email, Textarea, SingleSelect, Fieldset, GridRow, GridColumn and Honeypot, and the finishers SaveToDatabase, EmailToReceiver, EmailToSender, Confirmation and Redirect; other forms answer 501. Retries with the same `requestId` and body get the stored answer while the interaction has not expired, a second request while finishers run gets `202 processing`, and the command `tca-api-headless:forms:clean-up` ends abandoned runs and deletes expired interactions. No exactly-once guarantee. JSON only, from the site's origin or `tca_api_headless.forms.allowedOrigins`, never cached. The OpenAPI document types elements and answers as closed unions; the demo renders a contact form.
- Static product website in `website/` with its own design system (process-ink colours, drawn diagrams, quiet motion), bilingual feature proofs, an extension catalog and a fictional specimen site, built from a dedicated TYPO3 content fixture (not part of the extension package).
- Publishing options for the website (GitHub Pages, custom domain, other static hosts) in `website/HOSTING.md`.
- The website is published on GitHub Pages at https://maikschneider.github.io/tca-api-headless/ on every push to `main`.

[Unreleased]: https://github.com/maikschneider/tca-api-headless/compare/0.2.0...HEAD
[0.2.0]: https://github.com/maikschneider/tca-api-headless/compare/0.1.0...0.2.0
[0.1.0]: https://github.com/maikschneider/tca-api-headless/releases/tag/0.1.0
