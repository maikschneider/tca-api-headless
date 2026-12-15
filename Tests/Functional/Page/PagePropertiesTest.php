<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Pages 8600–8605 of Fixtures/PageProperties/pages.csv below page 5 of
 * Fixtures/pages_composition.csv, which inherits backend layout
 * "pagets__twoColumns" to its subpages. Page 8600 sets "pagets__numbered" for
 * its subpages, 8602 uses none itself and 8604 none for its subpages. Page 8600
 * and its German translation 8650 have their own media.
 */
final class PagePropertiesTest extends AbstractApiTestCase
{
    private const LAYOUTS = [
        4 => 'default',
        5 => 'default',
        6 => 'pagets__twoColumns',
        23 => 'pagets__numbered',
        8600 => 'pagets__twoColumns',
        8601 => 'pagets__numbered',
        8602 => 'none',
        8603 => 'pagets__numbered',
        8604 => 'pagets__numbered',
        8605 => 'none',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_composition', 'sys_file_storage', 'sys_file', 'sys_file_metadata'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/PageProperties/pages.csv');
    }

    #[Test]
    public function thePagePropertiesAreSent(): void
    {
        $page = $this->json($this->request('http://localhost/_api/headless_pages/8600'));

        self::assertSame('Props', $page['nav_title']);
        self::assertSame('A subtitle', $page['subtitle']);
        self::assertSame('An abstract', $page['abstract']);
        self::assertSame('2026-01-01T00:00:00+00:00', $page['lastUpdated']);
        self::assertSame(2, $page['layout']);

        $empty = $this->json($this->request('http://localhost/_api/headless_pages/8601'));
        self::assertSame(['', '', '', null, 0, []], [$empty['nav_title'], $empty['subtitle'], $empty['abstract'], $empty['lastUpdated'], $empty['layout'], $empty['media']]);
    }

    #[Test]
    public function aTranslationSendsItsOwnProperties(): void
    {
        $page = $this->json($this->request('http://localhost/de/_api/headless_pages/8600'));

        self::assertSame('Eig.', $page['nav_title']);
        self::assertSame('Ein Untertitel', $page['subtitle']);
        self::assertSame('Eine Zusammenfassung', $page['abstract']);
        self::assertSame('2026-01-02T00:00:00+00:00', $page['lastUpdated']);
    }

    #[Test]
    public function otherPageFieldsAreNotSent(): void
    {
        $page = $this->json($this->request('http://localhost/_api/headless_pages/8600'));

        foreach (['author', 'author_email', 'backend_layout_next_level', 'TSconfig', 'fe_group'] as $field) {
            self::assertArrayNotHasKey($field, $page);
        }
    }

    #[Test]
    public function theBackendLayoutIsTheOneTheFrontendUses(): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/pagelayout.typoscript']);

        foreach (self::LAYOUTS as $uid => $layout) {
            preg_match('#<body>\s*(\S*)\s*</body>#', (string)$this->request('http://localhost/?id=' . $uid)->getBody(), $frontend);
            self::assertSame($layout, $frontend[1] ?? null, 'Frontend ' . $uid);
            self::assertSame($layout, $this->json($this->request('http://localhost/_api/headless_pages/' . $uid))['backend_layout'], 'Page ' . $uid);
        }
        self::assertSame('pagets__twoColumns', $this->json($this->request('http://localhost/de/_api/headless_pages/8600'))['backend_layout']);
    }

    #[Test]
    public function theMediaAreSentAsImagesInTheRequestLanguage(): void
    {
        $media = $this->json($this->request('http://localhost/_api/headless_pages/8600'))['media'];

        self::assertCount(1, $media);
        self::assertSame(['Evening', 'Landscape'], [$media[0]['metadata']['title'], $media[0]['metadata']['alternative']]);
        self::assertSame(['default'], array_keys($media[0]['variants']));
        self::assertSame([2560, 1707], [$media[0]['variants']['default']['fallback']['width'], $media[0]['variants']['default']['fallback']['height']]);
        self::assertMatchesRegularExpression('#^http://localhost/fileadmin/\S+\.jpg$#', $media[0]['variants']['default']['fallback']['url']);

        $translated = $this->json($this->request('http://localhost/de/_api/headless_pages/8600'))['media'];
        self::assertCount(1, $translated);
        self::assertSame(['Abend', 'Landschaft'], [$translated[0]['metadata']['title'], $translated[0]['metadata']['alternative']]);
    }

    #[Test]
    public function theOpenApiDocumentTypesThePageProperties(): void
    {
        $document = $this->openApiDocument('main');
        $properties = $document['components']['schemas']['HeadlessPagesRead']['properties'];

        self::assertSame('string', $properties['backend_layout']['type']);
        self::assertSame('#/components/schemas/HeadlessImage', $properties['media']['items']['$ref'] ?? null, json_encode($properties['media'], JSON_THROW_ON_ERROR));
        foreach (['/_api/headless_pages/8600', '/de/_api/headless_pages/8600', '/_api/headless_pages/8601', '/_api/headless_pages/2'] as $path) {
            self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://localhost' . $path));
        }
    }
}
