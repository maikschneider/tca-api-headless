# tca-api-headless

Headless page delivery for TYPO3 on top of [TCA API](https://github.com/maikschneider/tca-api): editor-composed pages, typed content elements, navigation, SEO meta, forms of EXT:form, the frontend login of EXT:felogin and search results of EXT:indexed_search as JSON, described by TCA API's OpenAPI document.

> [!NOTE]
> Semantic versioning from 1.0.0 on: the API responses, the OpenAPI contract, the site settings and the [extension points](Documentation/ExtensionPoints/Index.rst) break only in a major version. The 0.x versions could break them in every minor version; see [Upgrading to 1.0](CHANGELOG.md#upgrading-to-10) before updating from one.

Requires `maikschneider/tca-api` ^2.5 and TYPO3 13.4 or 14.3.

## Installation

The 1.0 constraint applies once the release is published. Before publication, use the latest tagged release instead.

```bash
composer require "maikschneider/tca-api-headless:^1.0"
```

Add the site set `maikschneider/tca-api-headless` to every site that delivers headless pages. Sites without it don't serve the extension's resources.

```bash
curl https://example.org/_api/headless_pages/1
curl 'https://example.org/de/_api/headless_pages?path=/ueber-uns'
```

## Documentation

See [Documentation/](Documentation/Index.rst) for the site settings, the resources and the OpenAPI contract. [demo/](demo/README.md) holds an Astro frontend built on the generated types. [website/](website/README.md) is the bilingual static product site, with feature proofs, an extension catalog and a fictional bike workshop, built from its own TYPO3 content trees and published at <https://maikschneider.github.io/tca-api-headless/>.

The [production use-case matrix](Documentation/Readiness/Index.rst) records the required 1.0.0 scope with its API and reference-consumer evidence, known limits, scope decisions and compatibility policy. Releasing 1.0.0 is a separate gate.

## License

GPL-2.0-or-later, see [LICENSE.md](LICENSE.md).
