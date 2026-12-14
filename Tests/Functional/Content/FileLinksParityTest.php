<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Compares the file links elements of page 8300 (Fixtures/FileLinks/file_links.csv)
 * with the lists fluid_styled_content renders for them: the order of the files,
 * their names, and the icon, description, size and link target the element's
 * display settings show, built from what the API sends.
 */
final class FileLinksParityTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'fluid_styled_content'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/FileLinks/file_links.csv');
        $this->setUpFrontendRootPage(1, [
            'constants' => ['EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript'],
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/tables.typoscript',
            ],
        ]);
    }

    #[Test]
    public function fileLinksListWhatTheFrontendLists(): void
    {
        $this->assertParity('http://localhost/?id=8300', 'http://localhost/_api/headless_pages/8300', range(8301, 8310));
    }

    #[Test]
    public function translatedFileLinksListWhatTheFrontendLists(): void
    {
        $this->assertParity('http://localhost/de/?id=8300', 'http://localhost/de/_api/headless_pages/8300', [8310]);
    }

    #[Test]
    public function fileLinksWithCollectionsListWhatTheFrontendLists(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/FileLinks/file_collections.csv');
        FileCollectionsTest::writeCollectionFiles($this->instancePath);

        $this->assertParity('http://localhost/?id=8400', 'http://localhost/_api/headless_pages/8400', range(8401, 8404));
        $this->assertParity('http://localhost/de/?id=8400', 'http://localhost/de/_api/headless_pages/8400', [8404]);
    }

    /**
     * @param list<int> $uids the default-language uids of the elements on the page
     */
    private function assertParity(string $frontendUrl, string $apiUrl, array $uids): void
    {
        $frontend = self::frontendLists((string)$this->request($frontendUrl)->getBody());
        $page = $this->json($this->request($apiUrl));

        $lists = [];
        foreach ($page['regions']['main'] as $content) {
            $lists[$content['uid']] = self::fileList($content);
        }

        self::assertSame($uids, array_keys($lists));
        foreach ($lists as $uid => $list) {
            self::assertSame($frontend[$uid] ?? null, $list, 'File links ' . $uid);
        }
    }

    /**
     * A file links element of the API as fluid_styled_content renders it.
     *
     * @param array<string, mixed> $content
     * @return list<array<string, mixed>>
     */
    private static function fileList(array $content): array
    {
        return array_values(array_map(static fn (array $file): array => [
            'icon' => $content['uploads_type'] === 1 ? $file['extension'] : null,
            'name' => $file['metadata']['title'] ?? $file['name'],
            'description' => $content['uploads_description'] === 1 ? $file['metadata']['description'] : null,
            'size' => $content['filelink_size'] === 1,
            'target' => $content['target'] !== '' ? $content['target'] : null,
        ], $content['media']));
    }

    /**
     * The file lists of the frontend page by content uid (the default-language
     * uid, which the frontend's anchor carries for a translation too).
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private static function frontendLists(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);

        $lists = [];
        foreach ($xpath->query('//ul[contains(@class, "ce-uploads")]') ?: [] as $list) {
            if (!$list instanceof \DOMElement) {
                continue;
            }
            $files = [];
            foreach ($xpath->query('li', $list) ?: [] as $item) {
                if (!$item instanceof \DOMElement) {
                    continue;
                }
                $icon = (string)$xpath->evaluate('string(img/@src)', $item);
                $target = (string)$xpath->evaluate('string(div/a/@target)', $item);
                $files[] = [
                    'icon' => preg_match('#FileIcons/(\w+)\.gif#', $icon, $match) === 1 ? $match[1] : null,
                    'name' => trim((string)$xpath->evaluate('string(div/a/span[@class="ce-uploads-fileName"])', $item)),
                    'description' => $xpath->evaluate('count(div/span[@class="ce-uploads-description"])', $item) > 0
                        ? trim((string)$xpath->evaluate('string(div/span[@class="ce-uploads-description"])', $item))
                        : null,
                    'size' => $xpath->evaluate('count(div/span[@class="ce-uploads-filesize"])', $item) > 0,
                    'target' => $target !== '' ? $target : null,
                ];
            }
            $uid = (int)substr((string)$xpath->evaluate('string(ancestor::*[starts-with(@id, "c")][1]/@id)', $list), 1);
            $lists[$uid] = $files;
        }

        return $lists;
    }
}
