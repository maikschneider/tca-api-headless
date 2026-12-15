<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use MaikSchneider\TcaApiHeadless\Tests\Functional\Content\MediaFixture;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\StorageRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The response cache of a page whose videos have a poster (fixture
 * headless_media): the page follows edits of the poster image.
 */
final class MediaCacheTest extends AbstractCacheTestCase
{
    use MediaFixture;

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_media',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importMedia();
        copy(__DIR__ . '/../Fixtures/Files/landscape.jpg', $this->instancePath . '/fileadmin/clip.jpg');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function editingTheMetadataOfAPosterFlushesThePage(): void
    {
        $poster = self::mediaIn($this->warm('/_api/headless_pages/8600'))['Clip']['poster'];
        self::assertIsString($poster);

        $file = $this->get(StorageRepository::class)->findByUid(1)?->getFile('clip.jpg');
        self::assertInstanceOf(File::class, $file);
        $metaData = $file->getMetaData()->get();
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_file_metadata' => [(int)$metaData['uid'] => ['title' => 'Poster']]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        $this->fetch('/_api/headless_pages/8600', 'MISS');
    }
}
