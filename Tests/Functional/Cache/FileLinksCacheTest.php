<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\Event\AfterFileRenamedEvent;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The response cache of a page with file links elements (Fixtures/FileLinks):
 * the order and display of their files follow edits of the element, of the
 * files' metadata and, on TYPO3 14 with core's cache auto-tagging, of the files.
 */
final class FileLinksCacheTest extends AbstractCacheTestCase
{
    protected array $configurationToUseInTestInstance = [
        'SYS' => ['features' => ['frontend.cache.autoTagging' => true]],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/FileLinks/file_links.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function editingTheSortingFlushesThePage(): void
    {
        $this->warm('/_api/headless_pages/8300');

        $this->process(['tt_content' => [8301 => ['filelink_sorting' => 'name']]]);

        self::assertSame(['archive.zip', 'File9.jpg', 'file10.pdf', 'notes.txt'], self::fileNames($this->fetch('/_api/headless_pages/8300', 'MISS'), 'As referenced'));
    }

    #[Test]
    public function editingTheMetadataOfAFileFlushesThePage(): void
    {
        $this->warm('/_api/headless_pages/8300');

        $this->process(['sys_file_metadata' => [8302 => ['title' => 'Zulu']]]);

        self::assertSame(['file10.pdf', 'archive.zip', 'notes.txt', 'File9.jpg'], self::fileNames($this->fetch('/_api/headless_pages/8300', 'MISS'), 'By title'));
    }

    #[Test]
    public function editingTheTranslatedMetadataOfAFileFlushesTheTranslatedPage(): void
    {
        $this->warm('/de/_api/headless_pages/8300');

        $this->process(['sys_file_metadata' => [8352 => ['title' => 'Zulu DE']]]);

        self::assertSame(['file10.pdf', 'archive.zip', 'notes.txt', 'File9.jpg'], self::fileNames($this->fetch('/de/_api/headless_pages/8300', 'MISS'), 'Nach Titel'));
    }

    #[Test]
    public function aChangedFileFlushesThePage(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('TYPO3 13 flushes no cache tags when a file changes.');
        }
        $this->warm('/_api/headless_pages/8300');

        $file = $this->get(ResourceFactory::class)->getFileObject(8304);
        $this->get(EventDispatcherInterface::class)->dispatch(new AfterFileRenamedEvent($file, 'archive.zip'));

        $this->fetch('/_api/headless_pages/8300', 'MISS');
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
