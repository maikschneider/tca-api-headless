<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Composition\FileLinks;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\FileReference;

/**
 * File links elements of page 8300 (Fixtures/FileLinks/file_links.csv): their
 * display settings and their files in the order of their sorting settings.
 */
final class FileLinksTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/FileLinks/file_links.csv');
    }

    #[Test]
    public function fileLinksSendTheirDisplaySettings(): void
    {
        $content = $this->json($this->request('http://localhost/_api/headless_pages/8300'))['regions']['main'];

        self::assertSame(
            ['target' => '_blank', 'filelink_size' => 1, 'uploads_description' => 1, 'uploads_type' => 1],
            array_intersect_key($content[0], array_flip(['filelink_size', 'uploads_description', 'uploads_type', 'target'])),
        );
        self::assertSame([1, 0, 0, 0, 0, 1, 1, 0, 0, 0], array_column($content, 'filelink_size'));
        self::assertSame([1, 0, 0, 0, 0, 0, 0, 0, 1, 0], array_column($content, 'uploads_type'));
        foreach ($content as $element) {
            self::assertArrayNotHasKey('filelink_sorting', $element);
            self::assertArrayNotHasKey('filelink_sorting_direction', $element);
        }
    }

    #[Test]
    public function filesAreSortedByTheirSortingSettings(): void
    {
        $content = $this->json($this->request('http://localhost/_api/headless_pages/8300'))['regions']['main'];

        $files = [];
        foreach ($content as $element) {
            $files[$element['header']] = array_column($element['media'], 'name');
        }

        self::assertSame([
            'As referenced' => ['notes.txt', 'file10.pdf', 'archive.zip', 'File9.jpg'],
            'By name' => ['archive.zip', 'File9.jpg', 'file10.pdf', 'notes.txt'],
            'By name descending' => ['notes.txt', 'file10.pdf', 'File9.jpg', 'archive.zip'],
            'By extension' => ['File9.jpg', 'file10.pdf', 'notes.txt', 'archive.zip'],
            'By type' => ['notes.txt', 'File9.jpg', 'file10.pdf', 'archive.zip'],
            'By size' => ['archive.zip', 'File9.jpg', 'file10.pdf', 'notes.txt'],
            'By size descending' => ['notes.txt', 'file10.pdf', 'File9.jpg', 'archive.zip'],
            'By creation date' => ['File9.jpg', 'notes.txt', 'file10.pdf', 'archive.zip'],
            'By modification date' => ['archive.zip', 'file10.pdf', 'notes.txt', 'File9.jpg'],
            // The title of a reference overrides the title of the file.
            'By title' => ['File9.jpg', 'file10.pdf', 'archive.zip', 'notes.txt'],
        ], $files);
    }

    #[Test]
    public function aTranslationSortsByItsOwnFilesAndTheirTranslatedTitles(): void
    {
        $content = $this->json($this->request('http://localhost/de/_api/headless_pages/8300'))['regions']['main'];

        self::assertSame(['Nach Titel'], array_column($content, 'header'));
        self::assertSame(['Alpha DE', 'beta', 'delta', 'Gamma'], array_column(array_column($content[0]['media'], 'metadata'), 'title'));
    }

    #[Test]
    public function filesThePreloadDoesNotCoverAreReadAndSorted(): void
    {
        $row = ['uid' => 8302, 'CType' => 'uploads', 'filelink_sorting' => 'name', 'filelink_sorting_direction' => 'desc'];

        $references = $this->get(FileLinks::class)->preload('tt_content', [$row], null)?->find('media', 8302) ?? [];

        self::assertSame(['notes.txt', 'file10.pdf', 'File9.jpg', 'archive.zip'], array_map(static fn (FileReference $reference): string => $reference->getName(), $references));
    }

    #[Test]
    public function theDisplaySettingsAreTypedOnFileLinksOnly(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];
        $properties = $schemas['HeadlessContentUploadsRead']['properties'];

        self::assertSame('integer', $properties['filelink_size']['type'] ?? null);
        self::assertSame('integer', $properties['uploads_description']['type'] ?? null);
        self::assertSame('integer', $properties['uploads_type']['type'] ?? null);
        self::assertSame('string', $properties['target']['type'] ?? null);
        self::assertArrayNotHasKey('filelink_sorting', $properties);
        self::assertArrayNotHasKey('filelink_sorting_direction', $properties);
        self::assertArrayNotHasKey('uploads_type', $schemas['HeadlessContentTextRead']['properties']);
    }
}
