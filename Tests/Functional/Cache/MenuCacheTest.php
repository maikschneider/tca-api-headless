<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A cached page with menu content elements (Fixtures/Menu/menus.csv, page
 * 6000) is flushed by edits of what its menus show and expires when one of
 * them changes in time.
 */
final class MenuCacheTest extends AbstractCacheTestCase
{
    /** 2030-01-01, before the cache backend's upper expiry bound of 2038. */
    private const NOW = 1893456000;

    private const PAGE = '/_api/headless_pages/6000';

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Menu/menus.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
        $this->moveClockTo(self::NOW);
    }

    #[Test]
    public function editingAPageOfAMenuFlushesThePage(): void
    {
        $this->warm(self::PAGE);

        $this->process(['pages' => [6011 => ['title' => 'Edited child']]]);

        self::assertSame(['Edited child', 'In folder'], array_column(self::menu($this->fetch(self::PAGE, 'MISS'), 'Sitemap of alpha'), 'title'));
    }

    #[Test]
    public function editingASectionFlushesThePage(): void
    {
        $this->warm(self::PAGE);

        $this->process(['tt_content' => [6130 => ['header' => 'Edited section']]]);

        self::assertSame('Edited section', self::menu($this->fetch(self::PAGE, 'MISS'), 'Sections of subpages')[1]['sections'][0]['header']);
    }

    #[Test]
    public function categorizingContentFlushesThePage(): void
    {
        $this->warm(self::PAGE);

        $this->process(['tt_content' => [6142 => ['categories' => '6000']]]);

        self::assertContains(6142, array_column(self::menu($this->fetch(self::PAGE, 'MISS'), 'Categorized content'), 'uid'));
    }

    #[Test]
    public function categorizingContentFlushesAnEmptyCategorizedContentMenu(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_category_record_mm')->delete('sys_category_record_mm', ['tablenames' => 'tt_content']);
        // The shortcut of the page depends on all content already.
        $this->getConnectionPool()->getConnectionForTable('tt_content')->delete('tt_content', ['uid' => 6112]);
        $this->warm(self::PAGE);

        $this->process(['tt_content' => [6191 => ['categories' => '6000']]]);

        self::assertSame([6191], array_column(self::menu($this->fetch(self::PAGE, 'MISS'), 'Categorized content'), 'uid'));
    }

    #[Test]
    public function categorizingAPageFlushesThePage(): void
    {
        $this->warm(self::PAGE);

        $this->process(['pages' => [6010 => ['categories' => '6000']]]);

        self::assertContains(6010, array_column(self::menu($this->fetch(self::PAGE, 'MISS'), 'Categorized pages'), 'uid'));
    }

    #[Test]
    public function thePageExpiresWhenAPageOfAMenuStarts(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => self::NOW + 3600], ['uid' => 6021]);
        $this->warm(self::PAGE);

        $this->moveClockTo(self::NOW + 3540);
        self::assertSame([], self::menu($this->fetch(self::PAGE, 'HIT'), 'Sitemap of alpha')[0]['children']);

        $this->moveClockTo(self::NOW + 3660);
        self::assertSame(['Alpha grandchild'], array_column(self::menu($this->fetch(self::PAGE, 'MISS'), 'Sitemap of alpha')[0]['children'], 'title'));
    }

    #[Test]
    public function thePageExpiresWhenACategorizedPageStarts(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => self::NOW + 3600], ['uid' => 6002]);
        $this->warm(self::PAGE);

        $this->moveClockTo(self::NOW + 3540);
        self::assertSame([6001, 6008], array_column(self::menu($this->fetch(self::PAGE, 'HIT'), 'Categorized pages'), 'uid'));

        $this->moveClockTo(self::NOW + 3660);
        self::assertSame([6001, 6002, 6008], array_column(self::menu($this->fetch(self::PAGE, 'MISS'), 'Categorized pages'), 'uid'));
    }

    #[Test]
    public function thePageExpiresWhenACategorizedContentElementStarts(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['starttime' => self::NOW + 3600], ['uid' => 6120]);
        $this->warm(self::PAGE);

        $this->moveClockTo(self::NOW + 3540);
        self::assertSame([6191, 6130], array_column(self::menu($this->fetch(self::PAGE, 'HIT'), 'Categorized content'), 'uid'));

        $this->moveClockTo(self::NOW + 3660);
        self::assertSame([6191, 6130, 6120], array_column(self::menu($this->fetch(self::PAGE, 'MISS'), 'Categorized content'), 'uid'));
    }

    #[Test]
    public function thePageExpiresWhenARecentlyUpdatedPageGetsTooOld(): void
    {
        // Within the lifetime of a cache entry, a day: Beta was changed an hour less than seven days ago.
        $expiry = self::NOW + 3600;
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['SYS_LASTCHANGED' => $expiry - 7 * 86400], ['uid' => 6002]);
        $this->warm(self::PAGE);

        $this->moveClockTo($expiry - 60);
        self::assertContains(6002, array_column(self::menu($this->fetch(self::PAGE, 'HIT'), 'Recently updated'), 'uid'));

        $this->moveClockTo($expiry + 60);
        self::assertNotContains(6002, array_column(self::menu($this->fetch(self::PAGE, 'MISS'), 'Recently updated'), 'uid'));
    }

    /**
     * @param array<string, mixed> $page
     * @return list<array<string, mixed>>
     */
    private static function menu(array $page, string $header): array
    {
        foreach ($page['regions']['main'] as $content) {
            if ($content['header'] === $header) {
                return $content['menu'];
            }
        }
        self::fail('No content element "' . $header . '".');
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
