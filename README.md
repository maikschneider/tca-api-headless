# tca-api-headless

Deliver editor-composed TYPO3 pages as JSON, with typed content, navigation and SEO. Built on [TCA API](https://github.com/maikschneider/tca-api).

Requires TYPO3 13.4 or 14.3, PHP 8.2+, EXT:seo and TCA API 2.5 or later.

## Get started

1. Install the packages. The 1.0 constraint applies once the release is published; before publication, use the latest tagged release instead.

    ```bash
    composer require "maikschneider/tca-api-headless:^1.0" "maikschneider/tca-api:^2.5"
    ```

2. Add the site set in `config/sites/<identifier>/config.yaml`:

    ```yaml
    dependencies:
      - maikschneider/tca-api-headless
    ```

3. Set up the database, flush caches and request a page:

    ```bash
    vendor/bin/typo3 extension:setup
    vendor/bin/typo3 cache:flush
    curl 'https://cms.example.org/_api/headless_pages?path=/'
    ```

Continue with the [documentation](https://docs.typo3.org/p/maikschneider/tca-api-headless/main/en-us/) and [quick start](Documentation/QuickStart/Index.rst) to connect your frontend.

## Links

- [Astro demo](demo/README.md) · [Static website](website/README.md)
- [Changelog](CHANGELOG.md) · [Contributor coverage map](Tests/README.md)
- [GPL-2.0-or-later](LICENSE.md)
