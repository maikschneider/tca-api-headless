<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * An edit of a container's content flushes the cached pages that show it, on
 * the site "grid" with tca_api_headless.cache.enabled turned on: page 5000
 * holds a grid and a shortcut to a section on storage page 5001.
 */
final class ContainerCacheTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'workspaces'];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        'b13/container',
        __DIR__ . '/../Fixtures/Extensions/headless_grid',
    ];

    protected array $pathsToLinkInTestInstance = [];

    private const PAGE = 'http://grid.localhost/_api/headless_pages/5000';

    protected function setUp(): void
    {
        parent::setUp();

        // Copied for every test: FunctionalTestCase::tearDown() removes site configurations that aren't linked.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Container/cache-settings.yaml' => 'typo3conf/sites/grid/settings.yaml',
        ]);
        $this->get(CacheManager::class)->getCache('tca_api')->flush();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Container/grid.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(5000));
    }

    #[Test]
    public function editingAChildFlushesThePageOfItsContainer(): void
    {
        $this->warm();

        $this->process(['tt_content' => [5002 => ['header' => 'Edited child']]]);

        self::assertSame('Edited child', $this->fetch('MISS')['regions']['main'][1]['regions']['left'][0]['header']);
    }

    #[Test]
    public function editingAChildOfAReferencedContainerFlushesThePageOfTheShortcut(): void
    {
        $this->warm();

        $this->process(['tt_content' => [5021 => ['header' => 'Edited stored text']]]);

        self::assertSame('Edited stored text', $this->fetch('MISS')['regions']['main'][2]['records'][0]['regions'][210][0]['header']);
    }

    #[Test]
    public function addingAChildToAReferencedContainerFlushesThePageOfTheShortcut(): void
    {
        $this->warm();

        $this->process(['tt_content' => ['NEW1' => ['pid' => -5021, 'CType' => 'text', 'header' => 'Added stored text', 'colPos' => 210, 'tx_container_parent' => 5020]]]);

        self::assertSame(['Stored text', 'Added stored text'], array_column($this->fetch('MISS')['regions']['main'][2]['records'][0]['regions'][210], 'header'));
    }

    #[Test]
    public function thePageExpiresWhenAChildOfAReferencedContainerStarts(): void
    {
        // 2030-01-01, an hour after the clock and before the cache backend's upper expiry bound of 2038.
        $at = 1893456000;
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['starttime' => $at], ['uid' => 5021]);
        $this->moveClockTo($at - 3600);
        $this->warm();

        $this->moveClockTo($at - 60);
        self::assertSame([], $this->fetch('HIT')['regions']['main'][2]['records'][0]['regions'][210]);

        $this->moveClockTo($at + 60);
        self::assertSame('Stored text', $this->fetch('MISS')['regions']['main'][2]['records'][0]['regions'][210][0]['header']);
    }

    private function warm(): void
    {
        self::assertSame($this->fetch('MISS'), $this->fetch('HIT'));
    }

    /**
     * @param 'MISS'|'HIT' $cache the expected X-TCA-API-Cache header
     * @return array<string, mixed>
     */
    private function fetch(string $cache): array
    {
        $response = $this->request(self::PAGE);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($cache, $response->getHeaderLine('X-TCA-API-Cache'));

        return $this->json($response);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function process(array $data): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }
}
