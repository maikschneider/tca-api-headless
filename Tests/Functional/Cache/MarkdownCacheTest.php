<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Markdown pages are cached like the JSON of headless_pages and flushed by
 * the same edits; a cache hit still answers Markdown.
 */
final class MarkdownCacheTest extends AbstractCacheTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Markdown/markdown', 'sys_file_storage', 'sys_file', 'Cache/be_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function aCachedPageIsAnsweredAsMarkdown(): void
    {
        foreach (['/_api/headless_markdown/9400', '/_api/headless_markdown?path=/markdown'] as $path) {
            $markdown = $this->fetchMarkdown($path, 'MISS');
            self::assertSame($markdown, $this->fetchMarkdown($path, 'HIT'), $path);
        }
    }

    #[Test]
    public function eachPathIsCachedOnItsOwn(): void
    {
        self::assertStringStartsWith("# Markdown\n", $this->fetchMarkdown('/_api/headless_markdown?path=/markdown', 'MISS'));

        self::assertStringStartsWith("# Abstract only\n", $this->fetchMarkdown('/_api/headless_markdown?path=/abstract-only', 'MISS'));
        self::assertStringStartsWith("# Markdown\n", $this->fetchMarkdown('/_api/headless_markdown?path=/markdown', 'HIT'));
    }

    #[Test]
    public function editsOfThePageAndItsContentFlushTheMarkdown(): void
    {
        $path = '/_api/headless_markdown?path=/markdown';
        $this->fetchMarkdown($path, 'MISS');
        foreach ([['tt_content', ['header' => 'Edited header']], ['pages', ['title' => 'Edited title']]] as [$table, $values]) {
            $this->fetchMarkdown($path, 'HIT');

            $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
            $dataHandler->start([$table => [9400 => $values]], []);
            $dataHandler->process_datamap();
            self::assertSame([], $dataHandler->errorLog);

            self::assertStringContainsString(current($values), $this->fetchMarkdown($path, 'MISS'), $table);
        }
    }

    #[Test]
    public function theMarkdownExpiresWhenContentStarts(): void
    {
        $start = 1893456000;
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['starttime' => $start], ['uid' => 9401]);
        $this->moveClockTo($start - 3600);
        self::assertStringNotContainsString('Third level', $this->fetchMarkdown('/_api/headless_markdown/9400', 'MISS'));
        $this->fetchMarkdown('/_api/headless_markdown/9400', 'HIT');

        $this->moveClockTo($start + 60);

        self::assertStringContainsString('Third level', $this->fetchMarkdown('/_api/headless_markdown/9400', 'MISS'));
    }

    /**
     * @param 'MISS'|'HIT' $cache the expected X-TCA-API-Cache header
     */
    private function fetchMarkdown(string $path, string $cache): string
    {
        $response = $this->request('http://localhost' . $path);
        self::assertSame(200, $response->getStatusCode(), $path . ': ' . $response->getBody());
        self::assertSame($cache, $response->getHeaderLine('X-TCA-API-Cache'), $path);
        self::assertSame('text/markdown; charset=utf-8', $response->getHeaderLine('Content-Type'), $path);

        return (string)$response->getBody();
    }
}
