<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * A project's content types in the headless_content catalog (fixture extension
 * content_catalog: catalog_teaser with a processed, a related and an undeclared
 * column, catalog_accordion with inline items), delivered per site:
 * "catalog" (page 1800) lists text, the two project types and shortcut, and
 * table as fallback type; "main" (page 1810) keeps the built-in types.
 */
final class ContentCatalogTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'workspaces'];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/content_catalog',
    ];

    // Copied for every test instead of linked, so a test can change the settings of a site.
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        // The instance is reused for every test: undo the settings an earlier test wrote.
        $this->writeCatalogSettings((string)file_get_contents(__DIR__ . '/../Fixtures/Sites/catalog/settings.yaml'));
        foreach (['pages_catalog', 'tt_content_catalog', 'tx_contentcatalog_item', 'sys_category_catalog', 'sys_category_record_mm_catalog'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function eachSiteDeliversTheContentTypesItLists(): void
    {
        self::assertSame(
            [[1800, 'text'], [1801, 'catalog_teaser'], [1802, 'catalog_accordion'], [1803, 'table'], [1806, 'shortcut']],
            self::types($this->page('http://catalog.localhost/_api/headless_pages/1800')),
        );
        self::assertSame(
            [[1810, 'text'], [1812, 'table']],
            self::types($this->page('http://localhost/_api/headless_pages/1810')),
        );
    }

    #[Test]
    public function aCatalogTypeTheSiteDoesNotListCanBeAFallbackType(): void
    {
        $catalog = $this->page('http://catalog.localhost/_api/headless_pages/1800')['regions']['main'];
        $main = $this->page('http://localhost/_api/headless_pages/1810')['regions']['main'];

        self::assertSame(['uid' => 1803, 'CType' => 'table', 'header' => 'Prices'], $catalog[3]);
        self::assertSame(['head' => [], 'body' => [['x', 'y']], 'foot' => []], $main[1]['bodytext']);
    }

    #[Test]
    public function projectTypesCarryTheirProcessedRelatedAndNestedColumns(): void
    {
        [, $teaser, $accordion] = $this->page('http://catalog.localhost/_api/headless_pages/1800')['regions']['main'];

        self::assertSame([
            'uid' => 1801,
            'CType' => 'catalog_teaser',
            'header' => 'Teaser',
            'bodytext' => [['_type' => 'block', '_key' => 'k0', 'style' => 'normal', 'markDefs' => [], 'children' => [['_type' => 'span', '_key' => 'k1', 'marks' => [], 'text' => 'Teaser text']]]],
            'tx_contentcatalog_tags' => ['news', 'events'],
            'tx_contentcatalog_categories' => [
                ['@type' => 'HeadlessCategory', 'uid' => 1800, 'title' => 'News'],
                ['@type' => 'HeadlessCategory', 'uid' => 1801, 'title' => 'Events'],
            ],
        ], $teaser);
        self::assertSame([
            'uid' => 1802,
            'CType' => 'catalog_accordion',
            'header' => 'Questions',
            'tx_contentcatalog_items' => [
                ['@type' => 'TxContentcatalogItem', 'uid' => 1800, 'title' => 'First question', 'bodytext' => 'First answer'],
                ['@type' => 'TxContentcatalogItem', 'uid' => 1801, 'title' => 'Second question', 'bodytext' => 'Second answer'],
            ],
        ], $accordion);
    }

    #[Test]
    public function aShortcutHoldsTheReferencedContentOfTheTypesOfItsSite(): void
    {
        $shortcut = $this->page('http://catalog.localhost/_api/headless_pages/1800')['regions']['main'][4];

        self::assertSame([[1801, 'catalog_teaser'], [1803, 'table']], array_map(
            static fn (array $record): array => [$record['uid'], $record['CType']],
            $shortcut['records'],
        ));
        self::assertSame(['news', 'events'], $shortcut['records'][0]['tx_contentcatalog_tags']);
    }

    #[Test]
    public function theOpenApiDocumentOfEachSiteDescribesItsTypes(): void
    {
        $catalog = $this->openApiDocument('catalog')['components']['schemas'];
        $main = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame(['text', 'shortcut', 'catalog_teaser', 'catalog_accordion'], array_keys($catalog['HeadlessContentRead']['discriminator']['mapping']));
        self::assertSame(
            array_values($catalog['HeadlessContentRead']['discriminator']['mapping']),
            array_column($catalog['HeadlessContentRead']['oneOf'], '$ref'),
        );
        self::assertArrayNotHasKey('HeadlessContentTableRead', $catalog);
        self::assertArrayNotHasKey('HeadlessTable', $catalog);
        self::assertSame(['table'], $catalog['HeadlessContentFallbackRead']['properties']['CType']['enum']);
        self::assertSame(['type' => 'array', 'items' => ['type' => 'string']], $catalog['HeadlessContentCatalogTeaserRead']['properties']['tx_contentcatalog_tags']);
        self::assertSame(['@type', 'uid', 'title'], array_keys($catalog['HeadlessContentCatalogTeaserRead']['properties']['tx_contentcatalog_categories']['items']['properties']));
        self::assertSame(['@type', 'uid', 'title', 'bodytext'], array_keys($catalog['HeadlessContentCatalogAccordionRead']['properties']['tx_contentcatalog_items']['items']['properties']));
        self::assertArrayNotHasKey('tx_contentcatalog_internal', $catalog['HeadlessContentCatalogTeaserRead']['properties']);
        self::assertSame([], preg_grep('/Menu/', array_keys($catalog)));

        self::assertSame(
            [
                'text', 'textmedia', 'textpic', 'image', 'header', 'bullets', 'table', 'uploads', 'html', 'shortcut',
                'menu_abstract', 'menu_categorized_content', 'menu_categorized_pages', 'menu_pages', 'menu_recently_updated', 'menu_related_pages',
                'menu_section', 'menu_section_pages', 'menu_sitemap', 'menu_sitemap_pages', 'menu_subpages',
            ],
            array_keys($main['HeadlessContentRead']['discriminator']['mapping']),
        );
        self::assertSame([], preg_grep('/Catalog/', array_keys($main)));
    }

    #[Test]
    public function everyContentElementHasTheColumnsOfItsSchema(): void
    {
        $schemas = $this->openApiDocument('catalog')['components']['schemas'];
        $mapping = $schemas['HeadlessContentRead']['discriminator']['mapping'];
        foreach ($this->page('http://catalog.localhost/_api/headless_pages/1800')['regions']['main'] as $content) {
            $schema = isset($mapping[$content['CType']])
                ? $schemas[substr($mapping[$content['CType']], \strlen('#/components/schemas/'))]
                : $schemas['HeadlessContentFallbackRead'];
            self::assertSame([], array_diff(array_keys($content), array_keys($schema['properties'])), (string)$content['uid']);
            self::assertSame([], array_diff($schema['required'], array_keys($content)), (string)$content['uid']);
        }
    }

    #[Test]
    public function aSiteWithoutContentTypesHasOnlyItsFallbackTypes(): void
    {
        $this->writeCatalogSettings("tca_api_headless:\n  contentTypes: []\n  fallbackCTypes:\n    - catalog_teaser\n");

        self::assertSame(
            [['uid' => 1801, 'CType' => 'catalog_teaser', 'header' => 'Teaser']],
            $this->page('http://catalog.localhost/_api/headless_pages/1800')['regions']['main'],
        );
        $schemas = $this->openApiDocument('catalog')['components']['schemas'];
        self::assertSame([], $schemas['HeadlessContentRead']['not']);
        self::assertSame([], preg_grep('/^HeadlessContent.+Read$/', array_diff(array_keys($schemas), ['HeadlessContentFallbackRead'])));
    }

    #[Test]
    public function aListedTypeOutsideTheCatalogIsAnError(): void
    {
        $this->writeCatalogSettings("tca_api_headless:\n  contentTypes:\n    - text\n    - unknown_type\n");

        $response = $this->request('http://catalog.localhost/_api/headless_pages/1800');
        self::assertSame(500, $response->getStatusCode());

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessageMatches('/"unknown_type"/');
        $this->openApiDocument('catalog');
    }

    #[Test]
    public function aPreviewShowsHiddenContentOfAProjectType(): void
    {
        $contents = $this->preview(0);

        self::assertSame([1800, 1801, 1802, 1803, 1805, 1806], array_column($contents, 'uid'));
        self::assertSame(['draft'], $contents[4]['tx_contentcatalog_tags']);
        self::assertTrue($contents[4]['previewState']['hidden']);
    }

    #[Test]
    public function aPreviewInAWorkspaceDeliversTheTypesOfTheVersions(): void
    {
        // In the workspace, text 1800 became bullets, which the site doesn't list, and bullets 1804 became text.
        $contents = $this->preview(2);

        self::assertSame(
            [[1801, 'catalog_teaser'], [1802, 'catalog_accordion'], [1803, 'table'], [1804, 'text'], [1805, 'catalog_teaser'], [1806, 'shortcut']],
            array_map(static fn (array $content): array => [$content['uid'], $content['CType']], $contents),
        );
        self::assertSame('Bullets became text', $contents[3]['header']);
    }

    #[Test]
    public function aShortcutOfAFallbackTypeHasNoRecords(): void
    {
        $this->writeCatalogSettings("tca_api_headless:\n  contentTypes:\n    - text\n  fallbackCTypes:\n    - shortcut\n");

        self::assertSame(
            ['uid' => 1806, 'CType' => 'shortcut', 'header' => 'Shared'],
            $this->page('http://catalog.localhost/_api/headless_pages/1800')['regions']['main'][1],
        );
    }

    /**
     * The content of page 1800 in a preview of an administrator, live or in a workspace.
     *
     * @return list<array<string, mixed>>
     */
    private function preview(int $workspace): array
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Preview/catalog.csv');
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://catalog.localhost/_api/headless_pages/1800'))->withAddedHeader('X-TCA-API-Preview', '1'),
            (new InternalRequestContext())->withBackendUserId(1800)->withWorkspaceId($workspace),
        );
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response)['regions']['main'];
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $url): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());

        return $this->json($response);
    }

    /**
     * @param array<string, mixed> $page
     * @return array<array{mixed, mixed}>
     */
    private static function types(array $page): array
    {
        return array_map(static fn (array $content): array => [$content['uid'], $content['CType']], $page['regions']['main']);
    }

    private function writeCatalogSettings(string $yaml): void
    {
        file_put_contents($this->instancePath . '/typo3conf/sites/catalog/settings.yaml', $yaml);
        // The site configuration of an earlier request is cached.
        $this->get(CacheManager::class)->getCache('core')->flush();
    }
}
