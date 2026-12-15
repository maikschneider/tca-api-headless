<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The page_author fixture extension adds the author of a page to
 * headless_pages with a TCA API Override, like the documented example.
 */
final class PagePropertyOverrideTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/page_author',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_composition.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/PageProperties/pages.csv');
    }

    #[Test]
    public function anOverrideAddsAPageField(): void
    {
        self::assertSame('Jane Doe', $this->json($this->request('http://localhost/_api/headless_pages/8600'))['author']);

        $document = $this->openApiDocument('main');
        self::assertSame('string', $document['components']['schemas']['HeadlessPagesRead']['properties']['author']['type']);
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://localhost/_api/headless_pages/8600'));
    }
}
