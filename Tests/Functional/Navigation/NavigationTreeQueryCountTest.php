<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Navigation;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\CountingDriverMiddleware;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\QueryCounter;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * Counts the queries from right before the page handler runs to the response
 * (query_counter fixture extension) for navigation roots below page 1 with
 * subpage trees of different width and height. The site "main" reads two
 * levels.
 */
final class NavigationTreeQueryCountTest extends AbstractApiTestCase
{
    /** Root uid => subpages per level. */
    private const TREES = [
        100 => [],
        110 => [2],
        120 => [2, 2],
        150 => [10, 5],
        300 => [2, 2, 2],
    ];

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

        $this->createTrees();
    }

    #[Test]
    public function everyLevelCostsOneQuery(): void
    {
        $counts = $this->queryCounts('http://localhost/_api/headless_navigation/');

        self::assertSame($counts[100] + 1, $counts[110], json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertSame($counts[110], $counts[120], json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function theNumberOfQueriesDoesNotDependOnTheNumberOfPages(): void
    {
        $counts = $this->queryCounts('http://localhost/_api/headless_navigation/');

        self::assertSame($counts[120], $counts[150], json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertSame($counts[120], $counts[300], json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(9, $counts[120], json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function aTranslationCostsOneMoreQueryPerLevel(): void
    {
        $counts = $this->queryCounts('http://localhost/de/_api/headless_navigation/');

        self::assertSame($counts[100] + 2, $counts[110], json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertSame($counts[120], $counts[150], json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertSame($counts[120], $counts[300], json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(14, $counts[120], json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function linkPagesAndShortcutsCostNoQueryEach(): void
    {
        $this->createLeadingTree(2000, 1);
        $this->createLeadingTree(2100, 10);

        // The targets cost a few queries per tree: the target pages, their rootlines and translations.
        foreach (['http://localhost/_api/headless_navigation/' => 14, 'http://localhost/de/_api/headless_navigation/' => 22] as $baseUrl => $budget) {
            $counts = [];
            foreach ([2000 => 3, 2100 => 30] as $rootUid => $entries) {
                $response = $this->request($baseUrl . $rootUid);
                $counts[$rootUid] = QueryCounter::stop();
                $children = $this->json($response)['children'];

                self::assertCount($entries, $children);
                self::assertNotContains(null, array_column($children, 'target'), $baseUrl . $rootUid);
            }

            self::assertSame($counts[2000], $counts[2100], $baseUrl . ': ' . json_encode($counts, JSON_THROW_ON_ERROR));
            self::assertLessThanOrEqual($budget, $counts[2100], $baseUrl);
        }
    }

    /**
     * @return array<int, int> query count by root uid
     */
    private function queryCounts(string $baseUrl): array
    {
        $counts = [];
        foreach (array_keys(self::TREES) as $rootUid) {
            $response = $this->request($baseUrl . $rootUid);
            $counts[$rootUid] = QueryCounter::stop();

            self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
            self::assertSame(self::TREES[$rootUid] === [] ? 0 : self::TREES[$rootUid][0], \count($this->json($response)['children']));
        }

        return $counts;
    }

    /**
     * Below $rootUid, $count each of a shortcut to a page outside the tree, a
     * shortcut to its first subpage and a link to an external URL, every page
     * with a German translation, whose uid is the default uid + 1000.
     */
    private function createLeadingTree(int $rootUid, int $count): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $insert = static function (int $uid, int $pid, int $doktype, array $fields = []) use ($connection): void {
            foreach ([0, 1] as $language) {
                $connection->insert('pages', [
                    'uid' => $uid + 1000 * $language,
                    'pid' => $pid,
                    'title' => 'Page ' . $uid,
                    'slug' => '/page-' . $uid,
                    'doktype' => $doktype,
                    'sorting' => $uid,
                    'sys_language_uid' => $language,
                    'l10n_parent' => $language === 0 ? 0 : $uid,
                ] + $fields);
            }
        };
        $linkField = (new Typo3Version())->getMajorVersion() < 14 ? 'url' : 'link';

        $insert($rootUid, 1, 1);
        $insert($rootUid + 99, 1, 254);
        for ($i = 0; $i < $count; $i++) {
            $uid = $rootUid + 1 + 5 * $i;
            $insert($uid + 3, $rootUid + 99, 1);
            $insert($uid, $rootUid, 4, ['shortcut' => $uid + 3]);
            $insert($uid + 1, $rootUid, 4, ['shortcut_mode' => 1]);
            $insert($uid + 2, $uid + 1, 1);
            $insert($uid + 4, $rootUid, 3, [$linkField => 'https://example.org/' . $uid]);
        }
    }

    /**
     * Every page with a German translation, whose uid is the default uid + 1000.
     */
    private function createTrees(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $insert = static function (int $uid, int $pid, int $sorting) use ($connection): void {
            foreach ([0, 1] as $language) {
                $connection->insert('pages', [
                    'uid' => $uid + 1000 * $language,
                    'pid' => $pid,
                    'title' => 'Page ' . $uid,
                    'slug' => '/page-' . $uid,
                    'doktype' => 1,
                    'sorting' => $sorting,
                    'sys_language_uid' => $language,
                    'l10n_parent' => $language === 0 ? 0 : $uid,
                ]);
            }
        };

        foreach (self::TREES as $rootUid => $widths) {
            $insert($rootUid, 1, $rootUid);
            $nextUid = $rootUid + 1;
            $parents = [$rootUid];
            foreach ($widths as $width) {
                $children = [];
                foreach ($parents as $parent) {
                    for ($i = 0; $i < $width; $i++) {
                        $insert($nextUid, $parent, $i);
                        $children[] = $nextUid++;
                    }
                }
                $parents = $children;
            }
        }
    }
}
