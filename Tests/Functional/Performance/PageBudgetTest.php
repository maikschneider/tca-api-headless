<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Performance;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\CountingDriverMiddleware;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\QueryCounter;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Budgets of whole page requests of the site "performance" (fixtures
 * Performance/*.csv, response cache on): pages 9001, 9002 and 9003 with 1, 10
 * and 50 sections. A section is a text and media element with two images, two
 * categories and a page link, and a shortcut to a shortcut to a text and a
 * fallback-type element. Pages 9004 and 9005 show 1 and 10 page menus.
 * Documentation/Performance lists the measured numbers.
 */
final class PageBudgetTest extends AbstractApiTestCase
{
    private const SECTIONS = [9001 => 1, 9002 => 10, 9003 => 50];

    /** The queries of a page response that is not cached yet. */
    private const COMPOSITION_QUERIES = 54;

    /** The queries of a cached page response. */
    private const CACHE_HIT_QUERIES = 1;

    /** The queries of a page preview. */
    private const PREVIEW_QUERIES = 42;

    /** The queries each menu adds: unlike other content, menus are read one by one. */
    private const MENU_QUERIES = 5;

    /** The bytes a section adds to the response body. */
    private const SECTION_BYTES = 3300;

    /**
     * The lookups of processed images a section adds on TYPO3 13.4, whose
     * core looks up each size of an image per file reference; 14.3 reads
     * the processed files of an image once.
     */
    private const PROCESSED_IMAGE_QUERIES_13 = 7;

    private const ADMIN = 2;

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

        foreach (['sys_file_storage', 'sys_file', 'Performance/pages', 'Performance/tt_content', 'Performance/sys_file_reference', 'Performance/sys_category', 'Performance/sys_category_record_mm', 'Cache/be_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        // The first request of the process fills caches the others share, processed images among them.
        $this->get(CacheManager::class)->getCache('tca_api')->flush();
        $this->page(9001, 'MISS');
        $this->get(CacheManager::class)->getCache('tca_api')->flush();
    }

    #[Test]
    public function composingAPageCostsTheSameQueriesForEverySize(): void
    {
        $counts = [];
        foreach (self::SECTIONS as $uid => $sections) {
            [$queries] = $this->measure(fn (): ResponseInterface => $this->page($uid, 'MISS'), $sections);
            $counts[$sections] = self::withoutProcessedImageLookups($queries, $sections);
        }

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(self::COMPOSITION_QUERIES, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function aCachedPageCostsTheSameFewQueriesForEverySize(): void
    {
        $counts = [];
        foreach (self::SECTIONS as $uid => $sections) {
            $this->page($uid, 'MISS');
            [$counts[$sections]] = $this->measure(fn (): ResponseInterface => $this->page($uid, 'HIT'), $sections);
        }

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(self::CACHE_HIT_QUERIES, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function aPreviewCostsTheSameQueriesForEverySize(): void
    {
        $counts = [];
        foreach (self::SECTIONS as $uid => $sections) {
            [$queries] = $this->measure(fn (): ResponseInterface => $this->preview($uid), $sections);
            $counts[$sections] = self::withoutProcessedImageLookups($queries, $sections);
        }

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(self::PREVIEW_QUERIES, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function eachMenuCostsAFewQueriesOfItsOwn(): void
    {
        $counts = [];
        foreach ([9004 => 1, 9005 => 10] as $uid => $menus) {
            QueryCounter::start();
            $page = $this->json($this->page($uid, 'MISS'));
            $counts[$menus] = QueryCounter::stop();
            self::assertSame(['Sections 1', 'Sections 10'], array_column($page['regions']['main'][$menus - 1]['menu'], 'title'));
        }

        self::assertLessThanOrEqual(self::MENU_QUERIES, intdiv($counts[10] - $counts[1], 9), json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function eachSectionAddsTheSameBytes(): void
    {
        $bytes = [];
        foreach (self::SECTIONS as $uid => $sections) {
            [, $bytes[$sections]] = $this->measure(fn (): ResponseInterface => $this->page($uid, 'MISS'), $sections);
        }

        self::assertLessThanOrEqual(self::SECTION_BYTES, intdiv($bytes[10] - $bytes[1], 9), json_encode($bytes, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(self::SECTION_BYTES, intdiv($bytes[50] - $bytes[10], 40), json_encode($bytes, JSON_THROW_ON_ERROR));
    }

    /**
     * Runs a page request and asserts it composed all sections.
     *
     * @param \Closure(): ResponseInterface $request
     * @return array{int, int} the queries and the bytes of the response body
     */
    private function measure(\Closure $request, int $sections): array
    {
        QueryCounter::start();
        $response = $request();
        $count = QueryCounter::stop();

        $page = $this->json($response);
        self::assertCount(2 * $sections, $page['regions']['main']);
        self::assertCount(2, $page['regions']['main'][2 * $sections - 1]['records'][0]['records'], 'the nested shortcut of the last section');

        return [$count, \strlen((string)$response->getBody())];
    }

    /**
     * The queries of a page that composed its images, without the lookups
     * of processed images TYPO3 13.4 makes per file reference.
     */
    private static function withoutProcessedImageLookups(int $queries, int $sections): int
    {
        return (new Typo3Version())->getMajorVersion() < 14 ? $queries - self::PROCESSED_IMAGE_QUERIES_13 * $sections : $queries;
    }

    private function page(int $uid, string $cache): ResponseInterface
    {
        $response = $this->request('http://performance.localhost/_api/headless_pages/' . $uid);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($cache, $response->getHeaderLine('X-TCA-API-Cache'));

        return $response;
    }

    private function preview(int $uid): ResponseInterface
    {
        $context = (new InternalRequestContext())->withBackendUserId(self::ADMIN)->withWorkspaceId(0);
        $response = $this->executeFrontendSubRequest((new InternalRequest('http://performance.localhost/_api/headless_pages/' . $uid))->withAddedHeader('X-TCA-API-Preview', '1'), $context);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('', $response->getHeaderLine('X-TCA-API-Cache'));
        self::assertArrayHasKey('previewState', $this->json($response));

        return $response;
    }
}
