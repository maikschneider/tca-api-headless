<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The response cache on the site "catalog" (fixture extension content_catalog):
 * an edit of the related or nested records of a project's content type
 * flushes the page that shows them.
 */
final class ContentCatalogCacheTest extends AbstractCacheTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/content_catalog',
    ];

    private const PAGE = 'http://catalog.localhost/_api/headless_pages/1800';

    protected function setUp(): void
    {
        parent::setUp();

        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Cache/catalog-settings.yaml' => 'typo3conf/sites/catalog/settings.yaml',
        ]);
        foreach (['pages_catalog', 'tt_content_catalog', 'tx_contentcatalog_item', 'sys_category_catalog', 'sys_category_record_mm_catalog'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function editingANestedRecordFlushesThePage(): void
    {
        $this->warmCatalog();

        $this->process(['tx_contentcatalog_item' => [1801 => ['title' => 'Edited question']]]);

        self::assertSame(['First question', 'Edited question'], array_column($this->content($this->fetchCatalog('MISS'), 1802)['tx_contentcatalog_items'], 'title'));
    }

    #[Test]
    public function editingARelatedRecordFlushesThePage(): void
    {
        $this->warmCatalog();

        $this->process(['sys_category' => [1801 => ['title' => 'Edited topic']]]);

        self::assertSame(['News', 'Edited topic'], array_column($this->content($this->fetchCatalog('MISS'), 1801)['tx_contentcatalog_categories'], 'title'));
    }

    private function warmCatalog(): void
    {
        self::assertSame($this->fetchCatalog('MISS'), $this->fetchCatalog('HIT'));
    }

    /**
     * @param 'MISS'|'HIT' $cache
     * @return array<string, mixed>
     */
    private function fetchCatalog(string $cache): array
    {
        $response = $this->request(self::PAGE);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame($cache, $response->getHeaderLine('X-TCA-API-Cache'));

        return $this->json($response);
    }

    /**
     * @param array<string, mixed> $page
     * @return array<string, mixed>
     */
    private function content(array $page, int $uid): array
    {
        foreach ($page['regions']['main'] as $content) {
            if ($content['uid'] === $uid) {
                return $content;
            }
        }
        self::fail('The page has no content element ' . $uid . '.');
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function process(array $data): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }
}
