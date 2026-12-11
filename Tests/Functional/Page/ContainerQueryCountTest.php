<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Composition\PageContentReader;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\CountingDriverMiddleware;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\QueryCounter;
use PHPUnit\Framework\Attributes\Test;

/**
 * Counts the queries from right before the page handler runs to the response
 * (query_counter fixture extension) for pages of the site "grid" with
 * b13/container grids (fixture extension headless_grid), whose fallback type
 * adds a second pass.
 */
final class ContainerQueryCountTest extends AbstractApiTestCase
{
    private const SIZES = [1, 10, 50];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        'b13/container',
        __DIR__ . '/../Fixtures/Extensions/headless_grid',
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

    private int $uid = 6000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createPage(5000, 0, 'Grid home');
    }

    #[Test]
    public function containersCostNoQueryOfTheirOwn(): void
    {
        $counts = [];
        foreach (self::SIZES as $size) {
            $page = $this->createPage(++$this->uid, 5000, 'Containers ' . $size);
            for ($i = 0; $i < $size; $i++) {
                $this->createGrid($page, 0);
            }
            $counts[$size] = $this->queryCount($page, $size);
        }
        $flat = $this->createPage(++$this->uid, 5000, 'Text only');
        $this->createContent($flat, 'text', 0, 0);

        self::assertCount(1, array_unique([...$counts, $this->queryCount($flat, 1)]), json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(17, max($counts));
    }

    #[Test]
    public function nestingCostsNoQueryOfItsOwn(): void
    {
        $counts = [];
        foreach ([1, 5, PageContentReader::MAX_CONTAINER_DEPTH] as $depth) {
            $page = $this->createPage(++$this->uid, 5000, 'Depth ' . $depth);
            $parent = 0;
            for ($level = 0; $level < $depth; $level++) {
                $parent = $this->createContent($page, 'grid_section', $parent === 0 ? 0 : 210, $parent);
            }
            $counts[$depth] = $this->queryCount($page, 1);
        }

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function containersReferencedByShortcutsCostAConstantNumberOfQueries(): void
    {
        $counts = [];
        foreach (self::SIZES as $size) {
            $page = $this->createPage(++$this->uid, 5000, 'Shortcuts ' . $size);
            for ($i = 0; $i < $size; $i++) {
                $storage = $this->createPage(++$this->uid, 5000, 'Storage ' . $this->uid, 254);
                $grid = $this->createGrid($storage, 0);
                $this->createContent($page, 'shortcut', 0, 0, ['records' => 'tt_content_' . $grid]);
            }
            $counts[$size] = $this->queryCount($page, $size);
        }

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        // Four more than shortcuts to text: the content of the containers' pages, one read per pass, and its file references and categories.
        $plain = $this->createPage(++$this->uid, 5000, 'Shortcuts to text');
        for ($i = 0; $i < 10; $i++) {
            $storage = $this->createPage(++$this->uid, 5000, 'Storage ' . $this->uid, 254);
            $text = $this->createContent($storage, 'text', 0, 0);
            $this->createContent($plain, 'shortcut', 0, 0, ['records' => 'tt_content_' . $text]);
        }
        self::assertSame($this->queryCount($plain, 10) + 4, $counts[10]);
        foreach ($this->json($this->request('http://grid.localhost/_api/headless_pages/' . $page))['regions']['main'] as $shortcut) {
            self::assertSame([2, 1], [\count($shortcut['records'][0]['regions']['left']), \count($shortcut['records'][0]['regions']['right'])]);
        }
    }

    private function queryCount(int $pageUid, int $contentCount): int
    {
        $response = $this->request('http://grid.localhost/_api/headless_pages/' . $pageUid);
        $count = QueryCounter::stop();

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertCount($contentCount, $this->json($response)['regions']['main']);

        return $count;
    }

    /**
     * A two-column grid with two text elements on the left and a fallback-type element on the right.
     */
    private function createGrid(int $pid, int $colPos): int
    {
        $grid = $this->createContent($pid, 'grid_columns', $colPos, 0);
        $this->createContent($pid, 'text', 201, $grid);
        $this->createContent($pid, 'div', 202, $grid);
        $this->createContent($pid, 'text', 201, $grid);

        return $grid;
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function createContent(int $pid, string $cType, int $colPos, int $parent, array $fields = []): int
    {
        $uid = ++$this->uid;
        $this->getConnectionPool()->getConnectionForTable('tt_content')->insert('tt_content', $fields + [
            'uid' => $uid,
            'pid' => $pid,
            'sorting' => $uid,
            'colPos' => $colPos,
            'CType' => $cType,
            'header' => 'Content ' . $uid,
            'bodytext' => '<p>Text of <strong>' . $uid . '</strong></p>',
            'tx_container_parent' => $parent,
        ]);

        return $uid;
    }

    private function createPage(int $uid, int $pid, string $title, int $doktype = 1): int
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
            'uid' => $uid,
            'pid' => $pid,
            'title' => $title,
            'slug' => $pid === 0 ? '/' : '/page-' . $uid,
            'doktype' => $doktype,
            'is_siteroot' => $pid === 0 ? 1 : 0,
        ]);

        return $uid;
    }
}
