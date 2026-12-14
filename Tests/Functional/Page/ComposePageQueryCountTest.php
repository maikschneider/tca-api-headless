<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\CountingDriverMiddleware;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\QueryCounter;
use PHPUnit\Framework\Attributes\Test;

/**
 * Counts the queries from right before the page handler runs to the response
 * (query_counter fixture extension), for pages with 1, 10 and 50 content
 * elements of the site "main", whose fallback types add a second pass.
 */
final class ComposePageQueryCountTest extends AbstractApiTestCase
{
    private const CONTENT_COUNTS = [60 => 1, 61 => 10, 62 => 50];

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

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file.csv');
    }

    #[Test]
    public function contentWithoutMediaCostsAConstantNumberOfQueries(): void
    {
        $this->createPages(withMedia: false);

        $counts = $this->queryCounts();

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        // Ten of them are the page's own: its og_image, its categories, its URL for
        // the canonical, and its version in each site language with the URLs of
        // the two that fall back to the default language.
        self::assertLessThanOrEqual(21, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function contentWithMediaCostsAConstantNumberOfQueries(): void
    {
        $this->createPages(withMedia: true);

        $first = $this->queryCount(array_key_first(self::CONTENT_COUNTS));
        $counts = $this->queryCounts();

        self::assertLessThanOrEqual(24, $first);
        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(24, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function sortedFileLinksCostAsManyQueriesAsOtherContentWithMedia(): void
    {
        $this->createPages(withMedia: true, cType: 'uploads');

        $counts = $this->queryCounts();

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(24, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        $content = $this->json($this->request('http://localhost/_api/headless_pages/62'))['regions']['main'];
        self::assertSame([[1, 2], [1, 2]], [array_column($content[0]['media'], 'uid'), array_column($content[49]['media'], 'uid')]);
    }

    #[Test]
    public function fileLinksWithStaticCollectionsCostAConstantNumberOfQueries(): void
    {
        $this->createPages(withMedia: true, cType: 'uploads');
        $this->addStaticCollections();

        $counts = $this->queryCounts();

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        // Four more than without collections: the collections, their next start or
        // end, their file references and the file only they list. Like on the
        // frontend, every further file only collections list is read on its own.
        self::assertLessThanOrEqual(28, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        $content = $this->json($this->request('http://localhost/_api/headless_pages/62'))['regions']['main'];
        self::assertSame([[1, 2, 3], [1, 2, 3]], [array_column($content[0]['media'], 'uid'), array_column($content[49]['media'], 'uid')]);
    }

    #[Test]
    public function shortcutsCostAConstantNumberOfQueries(): void
    {
        $this->createShortcutPages();

        $counts = $this->queryCounts();

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        // Six more than text-only content: the referenced records of both passes,
        // the file references and categories of the catalog pass, and their pages
        // and the root page for the access check, one query per tree level.
        self::assertLessThanOrEqual(27, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        foreach ($this->json($this->request('http://localhost/_api/headless_pages/62'))['regions']['main'] as $shortcut) {
            self::assertCount(2, $shortcut['records']);
        }
    }

    /**
     * @return non-empty-array<int, int> query count by number of content elements
     */
    private function queryCounts(): array
    {
        $counts = [];
        foreach (self::CONTENT_COUNTS as $pageUid => $contentCount) {
            $counts[$contentCount] = $this->queryCount($pageUid);
        }

        return $counts;
    }

    private function queryCount(int $pageUid): int
    {
        $response = $this->request('http://localhost/_api/headless_pages/' . $pageUid);
        $count = QueryCounter::stop();

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertCount(self::CONTENT_COUNTS[$pageUid], $this->json($response)['regions']['main']);

        return $count;
    }

    /**
     * Text elements, or elements with two file references each: text and media
     * elements, or file links sorted by name, which reverses their references.
     */
    private function createPages(bool $withMedia, string $cType = 'textmedia'): void
    {
        $fileColumn = $cType === 'uploads' ? 'media' : 'assets';
        $connectionPool = $this->getConnectionPool();
        $contentUid = 1000;
        foreach (self::CONTENT_COUNTS as $pageUid => $contentCount) {
            $connectionPool->getConnectionForTable('pages')->insert('pages', [
                'uid' => $pageUid,
                'pid' => 1,
                'title' => 'Content ' . $contentCount,
                'slug' => '/content-' . $contentCount,
                'doktype' => 1,
            ]);
            for ($i = 0; $i < $contentCount; $i++) {
                $contentUid++;
                $connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
                    'uid' => $contentUid,
                    'pid' => $pageUid,
                    'sorting' => $i,
                    'CType' => $withMedia ? $cType : 'text',
                    'header' => 'Content ' . $contentUid,
                    'bodytext' => '<p>Text of <strong>' . $contentUid . '</strong></p>',
                    $fileColumn => $withMedia ? 2 : 0,
                    'filelink_sorting' => $cType === 'uploads' ? 'name' : '',
                ]);
                if (!$withMedia) {
                    continue;
                }
                foreach ($cType === 'uploads' ? [1 => 2, 2 => 1] : [1 => 1, 2 => 1] as $position => $file) {
                    $connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
                        'pid' => $pageUid,
                        'uid_local' => $file,
                        'uid_foreign' => $contentUid,
                        'tablenames' => 'tt_content',
                        'fieldname' => $fileColumn,
                        'sorting_foreign' => $position,
                    ]);
                }
            }
        }
    }

    /**
     * A static file collection for every file links element, with the first of
     * the element's files and a third one.
     */
    private function addStaticCollections(): void
    {
        $connectionPool = $this->getConnectionPool();
        $connectionPool->getConnectionForTable('sys_file')->insert('sys_file', [
            'uid' => 3,
            'storage' => 1,
            'identifier' => '/price-list.pdf',
            'name' => 'price-list.pdf',
            'extension' => 'pdf',
            'mime_type' => 'application/pdf',
            'type' => 5,
            'size' => 2048,
        ]);
        $contentUid = 1000;
        foreach (self::CONTENT_COUNTS as $pageUid => $contentCount) {
            for ($i = 0; $i < $contentCount; $i++) {
                $contentUid++;
                $connectionPool->getConnectionForTable('sys_file_collection')->insert('sys_file_collection', [
                    'uid' => $contentUid,
                    'pid' => $pageUid,
                    'title' => 'Collection ' . $contentUid,
                    'type' => 'static',
                    'files' => 2,
                ]);
                foreach ([1 => 1, 2 => 3] as $position => $file) {
                    $connectionPool->getConnectionForTable('sys_file_reference')->insert('sys_file_reference', [
                        'pid' => $pageUid,
                        'uid_local' => $file,
                        'uid_foreign' => $contentUid,
                        'tablenames' => 'sys_file_collection',
                        'fieldname' => 'files',
                        'sorting_foreign' => $position,
                    ]);
                }
                $connectionPool->getConnectionForTable('tt_content')->update('tt_content', ['file_collections' => (string)$contentUid], ['uid' => $contentUid]);
            }
        }
    }

    /**
     * Shortcuts, each to a text element and a fallback-type element on a
     * storage page of its own.
     */
    private function createShortcutPages(): void
    {
        $connectionPool = $this->getConnectionPool();
        $contentUid = 1000;
        $storageUid = 100;
        foreach (self::CONTENT_COUNTS as $pageUid => $contentCount) {
            $connectionPool->getConnectionForTable('pages')->insert('pages', [
                'uid' => $pageUid,
                'pid' => 1,
                'title' => 'Shortcuts ' . $contentCount,
                'slug' => '/shortcuts-' . $contentCount,
                'doktype' => 1,
            ]);
            for ($i = 0; $i < $contentCount; $i++) {
                $storageUid++;
                $connectionPool->getConnectionForTable('pages')->insert('pages', [
                    'uid' => $storageUid,
                    'pid' => 1,
                    'title' => 'Storage ' . $storageUid,
                    'doktype' => 254,
                ]);
                $references = [];
                foreach (['text', 'div'] as $cType) {
                    $references[] = ++$contentUid;
                    $connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
                        'uid' => $contentUid,
                        'pid' => $storageUid,
                        'CType' => $cType,
                        'header' => 'Content ' . $contentUid,
                        'bodytext' => '<p>Text of <strong>' . $contentUid . '</strong></p>',
                    ]);
                }
                $connectionPool->getConnectionForTable('tt_content')->insert('tt_content', [
                    'uid' => ++$contentUid,
                    'pid' => $pageUid,
                    'sorting' => $i,
                    'CType' => 'shortcut',
                    'header' => 'Shortcut ' . $contentUid,
                    'records' => implode(',', $references),
                ]);
            }
        }
    }
}
