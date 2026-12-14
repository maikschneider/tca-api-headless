<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * File links elements with file collections on pages 8400 and 8401
 * (Fixtures/FileLinks/file_collections.csv): static ones, folders (files
 * written by writeCollectionFiles()) and categories.
 */
final class FileCollectionsTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/FileLinks/file_collections.csv');
        self::writeCollectionFiles($this->instancePath);
    }

    /**
     * The files of the folder collections, in fileadmin and in the private storage.
     */
    public static function writeCollectionFiles(string $instancePath): void
    {
        foreach (['fileadmin/file-collections/folder/charlie.txt', 'fileadmin/file-collections/folder/sub/echo.txt', 'private-files/secret.txt'] as $path) {
            GeneralUtility::mkdir_deep(\dirname($instancePath . '/' . $path));
            file_put_contents($instancePath . '/' . $path, $path);
        }
    }

    #[Test]
    public function staticFolderAndCategoryCollectionsAreResolved(): void
    {
        $files = $this->fileNames('http://localhost/_api/headless_pages/8400');

        self::assertSame(['beta.txt', 'alpha.pdf'], $files['Static']);
        self::assertSame(['charlie.txt'], $files['Folder']);
        self::assertEqualsCanonicalizing(['charlie.txt', 'echo.txt'], $files['Recursive folder']);
        self::assertEqualsCanonicalizing(['gamma.jpg', 'epsilon.txt'], $files['Category']);
    }

    #[Test]
    public function filesOfCollectionsCarryTheirMetadataAndTheOverridesOfTheirReferences(): void
    {
        $media = $this->media('http://localhost/_api/headless_pages/8400');

        self::assertSame([null, 'Zeta'], array_column(array_column($media['Static'], 'metadata'), 'title'));
        self::assertSame(['/fileadmin/file-collections/static/beta.txt', '/fileadmin/file-collections/static/alpha.pdf'], array_column($media['Static'], 'publicUrl'));
        self::assertSame(['/fileadmin/file-collections/folder/charlie.txt'], array_column($media['Folder'], 'publicUrl'));
        $gamma = array_values(array_filter($media['Category'], static fn (array $file): bool => $file['name'] === 'gamma.jpg'))[0];
        self::assertSame(['title' => 'Gamma', 'description' => 'A photo'], $gamma['metadata']);
    }

    #[Test]
    public function aTranslationListsTheFilesOfItsCollectionsWithTheirTranslatedMetadata(): void
    {
        $content = $this->json($this->request('http://localhost/de/_api/headless_pages/8400'))['regions']['main'];

        self::assertSame(['Kategorie'], array_column($content, 'header'));
        $titles = array_column(array_column($content[0]['media'], 'metadata'), 'title');
        self::assertEqualsCanonicalizing(['Gamma DE', null], $titles);
    }

    #[Test]
    public function hiddenScheduledMissingAndPrivateCollectionsListNoFiles(): void
    {
        self::assertSame([], $this->fileNames('http://localhost/_api/headless_pages/8401')['Restricted']);
    }

    #[Test]
    public function filesAreListedOnceAfterTheReferencedFiles(): void
    {
        // epsilon.txt is referenced and in the category collection.
        self::assertSame(
            ['epsilon.txt', 'gamma.jpg', 'beta.txt', 'alpha.pdf', 'charlie.txt'],
            $this->fileNames('http://localhost/_api/headless_pages/8401')['Mixed'],
        );
    }

    #[Test]
    public function filesOfCollectionsAreSortedWithTheReferencedFiles(): void
    {
        self::assertSame(
            ['gamma.jpg', 'epsilon.txt', 'charlie.txt', 'beta.txt', 'alpha.pdf'],
            $this->fileNames('http://localhost/_api/headless_pages/8401')['Mixed by name descending'],
        );
    }

    /**
     * @return array<string, list<string>> file names by content header
     */
    private function fileNames(string $url): array
    {
        return array_map(static fn (array $media): array => array_column($media, 'name'), $this->media($url));
    }

    /**
     * @return array<string, list<array<string, mixed>>> files by content header
     */
    private function media(string $url): array
    {
        $media = [];
        foreach ($this->json($this->request($url))['regions']['main'] as $content) {
            $media[$content['header']] = $content['media'];
        }

        return $media;
    }
}
