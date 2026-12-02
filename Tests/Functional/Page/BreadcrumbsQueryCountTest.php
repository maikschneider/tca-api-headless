<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\CountingDriverMiddleware;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\QueryCounter;
use PHPUnit\Framework\Attributes\Test;

/**
 * Counts the queries of the breadcrumb listener alone (breadcrumb_query_counter
 * fixture extension) for page 700 of Fixtures/pages_breadcrumbs.csv right
 * below the site root and page 708 nine levels deep.
 */
final class BreadcrumbsQueryCountTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/breadcrumb_query_counter',
    ];

    protected array $configurationToUseInTestInstance = [
        'DB' => [
            'Connections' => [
                'Default' => [
                    'driverMiddlewares' => [
                        'tca-api-headless/query-counter' => ['target' => CountingDriverMiddleware::class],
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_breadcrumbs.csv');
    }

    #[Test]
    public function theTrailReusesTheRootlineOfThePageHandler(): void
    {
        self::assertSame(0, $this->queryCount('http://localhost/_api/headless_pages/700'));
        self::assertSame(0, $this->queryCount('http://localhost/_api/headless_pages/708'));
        self::assertSame(0, $this->queryCount('http://localhost/de/_api/headless_pages/708'));
    }

    #[Test]
    public function onlyTheUrlsOfPagesFallingBackToTheDefaultLanguageCostQueries(): void
    {
        // The router reads the missing translation of each of the four pages in the trail.
        self::assertSame(4, $this->queryCount('http://localhost/es/_api/headless_pages/708'));
    }

    private function queryCount(string $url): int
    {
        $response = $this->request($url);
        $count = QueryCounter::stop();

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertNotEmpty($this->json($response)['breadcrumbs']);

        return $count;
    }
}
