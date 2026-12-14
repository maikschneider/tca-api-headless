<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use MaikSchneider\TcaApiHeadless\Tests\Functional\Content\FileCollectionsTest;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The response cache of pages with file links elements that list file
 * collections (Fixtures/FileLinks/file_collections.csv): it follows edits of
 * the collections, their start times and category assignments of files.
 */
final class FileCollectionsCacheTest extends AbstractCacheTestCase
{
    private const START = 1893456000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/FileLinks/file_collections.csv');
        FileCollectionsTest::writeCollectionFiles($this->instancePath);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function showingAHiddenCollectionFlushesThePage(): void
    {
        $this->warm('/_api/headless_pages/8401');

        $this->process(['sys_file_collection' => [8405 => ['hidden' => 0]]]);

        self::assertSame(['delta.zip'], self::fileNames($this->fetch('/_api/headless_pages/8401', 'MISS'), 'Restricted'));
    }

    #[Test]
    public function editingAReferenceOfAStaticCollectionFlushesThePage(): void
    {
        $this->warm('/_api/headless_pages/8400');

        // The references are stored with their collection on page 8402.
        $this->process(['sys_file_reference' => [8402 => ['title' => 'Omega']]]);

        $page = $this->fetch('/_api/headless_pages/8400', 'MISS');
        self::assertSame([null, 'Omega'], array_column(array_column($page['regions']['main'][0]['media'], 'metadata'), 'title'));
    }

    #[Test]
    public function editingTheFolderOfACollectionFlushesThePage(): void
    {
        $this->warm('/_api/headless_pages/8400');

        $this->process(['sys_file_collection' => [8402 => ['folder_identifier' => '1:/file-collections/folder/sub/']]]);

        self::assertSame(['echo.txt'], self::fileNames($this->fetch('/_api/headless_pages/8400', 'MISS'), 'Folder'));
    }

    #[Test]
    public function categorizingAnotherFileFlushesThePage(): void
    {
        $this->warm('/_api/headless_pages/8400');

        $this->process(['sys_file_metadata' => [8404 => ['categories' => '8400']]]);

        self::assertContains('delta.zip', self::fileNames($this->fetch('/_api/headless_pages/8400', 'MISS'), 'Category'));
    }

    #[Test]
    public function thePageExpiresWhenACollectionStarts(): void
    {
        $this->moveClockTo(self::START - 3600);
        self::assertSame([], self::fileNames($this->warm('/_api/headless_pages/8401'), 'Restricted'));

        $this->moveClockTo(self::START + 60);

        self::assertSame(['delta.zip'], self::fileNames($this->fetch('/_api/headless_pages/8401', 'MISS'), 'Restricted'));
    }

    #[Test]
    public function thePageExpiresWithThePageOfItsStaticCollections(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['endtime' => self::START - 1800], ['uid' => 8402]);
        $this->moveClockTo(self::START - 3600);
        $this->warm('/_api/headless_pages/8400');

        $this->moveClockTo(self::START - 1740);

        $this->fetch('/_api/headless_pages/8400', 'MISS');
    }

    /**
     * @param array<string, mixed> $page
     * @return list<string>
     */
    private static function fileNames(array $page, string $header): array
    {
        foreach ($page['regions']['main'] as $content) {
            if ($content['header'] === $header) {
                return array_column($content['media'], 'name');
            }
        }
        self::fail('The page has no content element "' . $header . '".');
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
