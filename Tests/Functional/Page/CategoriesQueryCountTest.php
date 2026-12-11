<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\CountingDriverMiddleware;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\QueryCounter;
use PHPUnit\Framework\Attributes\Test;

/**
 * Counts the queries of pages with 1, 10 and 50 text elements of the site
 * "main" (query_counter fixture extension), each in two categories of their
 * own, three levels deep: Topic > Subject > Tag.
 */
final class CategoriesQueryCountTest extends AbstractApiTestCase
{
    private const CONTENT_COUNTS = [7150 => 1, 7151 => 10, 7152 => 50];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/query_counter',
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

    #[Test]
    public function categoriesCostOneQueryPerLevelOfTheirTree(): void
    {
        $this->createPages();
        $uncategorized = $this->queryCounts();
        $this->createCategories();
        $categorized = $this->queryCounts();

        self::assertCount(1, array_unique($categorized), json_encode($categorized, JSON_THROW_ON_ERROR));
        // The parents of the tags, and the parents of these.
        self::assertSame(max($uncategorized) + 2, max($categorized), json_encode([$uncategorized, $categorized], JSON_THROW_ON_ERROR));
        $content = $this->json($this->request('http://localhost/_api/headless_pages/7152'))['regions']['main'][49];
        self::assertSame(['Topic', 'Topic'], array_column(array_column(array_column($content['categories'], 'parent'), 'parent'), 'title'));
    }

    /**
     * @return non-empty-array<int, int> query count by number of content elements
     */
    private function queryCounts(): array
    {
        $counts = [];
        foreach (self::CONTENT_COUNTS as $pageUid => $contentCount) {
            $response = $this->request('http://localhost/_api/headless_pages/' . $pageUid);
            $counts[$contentCount] = QueryCounter::stop();
            self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
            self::assertCount($contentCount, $this->json($response)['regions']['main']);
        }

        return $counts;
    }

    private function createPages(): void
    {
        $connectionPool = $this->getConnectionPool();
        $contentUid = 7150;
        foreach (self::CONTENT_COUNTS as $pageUid => $contentCount) {
            $connectionPool->getConnectionForTable('pages')->insert('pages', [
                'uid' => $pageUid,
                'pid' => 1,
                'title' => 'Content ' . $contentCount,
                'slug' => '/content-' . $contentCount,
                'doktype' => 1,
            ]);
            for ($i = 0; $i < $contentCount; $i++) {
                $connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
                    'uid' => ++$contentUid,
                    'pid' => $pageUid,
                    'sorting' => $i,
                    'CType' => 'text',
                    'header' => 'Content ' . $contentUid,
                ]);
            }
        }
    }

    /**
     * Two tags for every content element, each with a subject of its own in
     * the same topic.
     */
    private function createCategories(): void
    {
        $connectionPool = $this->getConnectionPool();
        $connectionPool->getConnectionForTable('sys_category')->insert('sys_category', ['uid' => 7150, 'title' => 'Topic']);
        $categoryUid = 7200;
        foreach ($connectionPool->getConnectionForTable('tt_content')->select(['uid'], 'tt_content', ['CType' => 'text'])->fetchFirstColumn() as $contentUid) {
            foreach ([1, 2] as $position) {
                $subject = ++$categoryUid;
                $connectionPool->getConnectionForTable('sys_category')->insert('sys_category', ['uid' => $subject, 'title' => 'Subject ' . $subject, 'parent' => 7150]);
                $tag = ++$categoryUid;
                $connectionPool->getConnectionForTable('sys_category')->insert('sys_category', ['uid' => $tag, 'title' => 'Tag ' . $tag, 'parent' => $subject]);
                $connectionPool->getConnectionForTable('sys_category_record_mm')->insert('sys_category_record_mm', [
                    'uid_local' => $tag,
                    'uid_foreign' => $contentUid,
                    'tablenames' => 'tt_content',
                    'fieldname' => 'categories',
                    'sorting_foreign' => $position,
                ]);
            }
            $connectionPool->getConnectionForTable('tt_content')->update('tt_content', ['categories' => 2], ['uid' => $contentUid]);
        }
    }
}
