# tca-api-headless

Headless page delivery for TYPO3 on top of [TCA API](https://github.com/maikschneider/tca-api): editor-composed pages, typed content elements, navigation, SEO meta and forms of EXT:form as JSON, described by TCA API's OpenAPI document.

> [!WARNING]
> In active development. Until 1.0.0 every minor version (0.x) may contain breaking changes to the API responses, the OpenAPI contract, site settings and PHP classes; there is no stability promise yet. Pin a minor version and read the [changelog](CHANGELOG.md) before updating.

Requires `maikschneider/tca-api` ^2.4 and TYPO3 13.4 or 14.3.

## Installation

0.1.0 is being prepared; it has not been tagged or published. Until then, install the development branch with `composer require maikschneider/tca-api-headless:dev-main` (it follows ongoing development, not a pinned minor version).

Once 0.1.0 is released:

```bash
composer require "maikschneider/tca-api-headless:^0.1"
```

Add the site set `maikschneider/tca-api-headless` to every site that delivers headless pages. Sites without it don't serve the extension's resources.

```bash
curl https://example.org/_api/headless_pages/1
curl 'https://example.org/de/_api/headless_pages?path=/ueber-uns'
```

## Documentation

See [Documentation/](Documentation/Index.rst) for the site settings, the resources and the OpenAPI contract. [demo/](demo/README.md) holds an Astro frontend built on the generated types. [website/](website/README.md) is the bilingual static product site, with feature proofs, an extension catalog and a fictional bike workshop, built from its own TYPO3 content trees and published at <https://maikschneider.github.io/tca-api-headless/>.

## License

GPL-2.0-or-later, see [LICENSE.md](LICENSE.md).
