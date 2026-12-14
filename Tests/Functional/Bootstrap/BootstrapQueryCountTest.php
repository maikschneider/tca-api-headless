<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Bootstrap;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\CountingDriverMiddleware;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\QueryCounter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * Counts the queries from right before the bootstrap handler runs to the
 * response (query_counter fixture extension), with no, one and two
 * navigations: the site sections cost none, each navigation at most what its
 * headless_navigation request costs.
 */
final class BootstrapQueryCountTest extends AbstractApiTestCase
{
    protected array $pathsToLinkInTestInstance = [];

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

        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_access.csv');
    }

    #[Test]
    #[DataProvider('languages')]
    public function eachNavigationCostsAtMostWhatItsOwnRequestCosts(string $language): void
    {
        $api = 'http://localhost/' . $language . '_api/';
        $navigation = [];
        foreach ([1, 400] as $pageUid) {
            $navigation[$pageUid] = $this->queriesOf($api . 'headless_navigation/' . $pageUid);
        }
        $bootstrap = [];
        foreach (['none' => [], 'one' => ['main:1'], 'two' => ['main:1', 'access:400']] as $case => $navigations) {
            $this->setNavigations($navigations);
            $bootstrap[$case] = $this->queriesOf($api . 'headless_bootstrap');
        }
        $counts = json_encode([$navigation, $bootstrap], JSON_THROW_ON_ERROR);

        self::assertSame(0, $bootstrap['none'], $counts);
        self::assertSame($navigation[1], $bootstrap['one'], $counts);
        // Reads both navigations need, such as the rootline of the root page, are done once.
        self::assertGreaterThan($bootstrap['one'], $bootstrap['two'], $counts);
        self::assertLessThanOrEqual($navigation[1] + $navigation[400], $bootstrap['two'], $counts);
        self::assertLessThanOrEqual(30, $bootstrap['two'], $counts);
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function languages(): \Generator
    {
        yield 'English' => [''];
        yield 'German' => ['de/'];
    }

    private function queriesOf(string $url): int
    {
        $response = $this->request($url);
        $count = QueryCounter::stop();
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $count;
    }

    /**
     * @param list<string> $navigations
     */
    private function setNavigations(array $navigations): void
    {
        $file = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        $settings = Yaml::parseFile($file);
        $settings['tca_api_headless']['bootstrap']['navigations'] = $navigations;
        file_put_contents($file, Yaml::dump($settings, 99, 2));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }
}
