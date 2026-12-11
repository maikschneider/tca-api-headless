<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The response cache of pages with categories (Fixtures/Categories), one with
 * categorized content and one without content: an edit of a category, of an
 * ancestor of one or a new translation flushes the page; a scheduled category
 * expires it when it starts.
 */
final class CategoriesCacheTest extends AbstractCacheTestCase
{
    private const PAGE = '/_api/headless_pages/7100';

    private const PAGE_WITHOUT_CONTENT = '/_api/headless_pages/7103';

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Categories/categories.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function editingTheAncestorOfACategoryFlushesThePage(): void
    {
        $this->warm(self::PAGE);

        $this->process(['sys_category' => [7100 => ['title' => 'Themes']]]);

        $jazz = $this->fetch(self::PAGE, 'MISS')['regions']['main'][0]['categories'][0];
        self::assertSame('Themes', $jazz['parent']['parent']['title']);
    }

    #[Test]
    public function translatingACategoryFlushesTheTranslatedPage(): void
    {
        self::assertSame(['Musik'], array_column($this->warm('/de' . self::PAGE)['categories'], 'title'));

        $dataHandler = $this->process([], ['sys_category' => [7105 => ['localize' => 1]]]);
        $translation = (int)$dataHandler->copyMappingArray_merged['sys_category'][7105];
        $this->process(['sys_category' => [$translation => ['title' => 'Sport (de)', 'hidden' => 0]]]);

        self::assertSame(['Sport (de)', 'Musik'], array_column($this->fetch('/de' . self::PAGE, 'MISS')['categories'], 'title'));
    }

    #[Test]
    public function aScheduledCategoryExpiresThePageWhenItStarts(): void
    {
        $this->moveClockTo(1924992000 - 3600);
        $page = $this->warm(self::PAGE);
        self::assertSame(['Sport', 'Music'], array_column($page['categories'], 'title'));
        self::assertSame(['Jazz', 'Music'], array_column($page['regions']['main'][0]['categories'], 'title'));

        $this->moveClockTo(1924992000 + 60);

        $page = $this->fetch(self::PAGE, 'MISS');
        self::assertSame(['Sport', 'Music', 'Scheduled'], array_column($page['categories'], 'title'));
        self::assertSame(['Jazz', 'Scheduled', 'Music'], array_column($page['regions']['main'][0]['categories'], 'title'));
    }

    #[Test]
    public function showingAHiddenCategoryFlushesThePage(): void
    {
        $this->warm(self::PAGE);
        $this->warm(self::PAGE_WITHOUT_CONTENT);

        $this->process(['sys_category' => [7103 => ['hidden' => 0]]]);

        self::assertSame(['Jazz', 'Hidden', 'Music'], array_column($this->fetch(self::PAGE, 'MISS')['regions']['main'][0]['categories'], 'title'));
        self::assertSame(['Sport', 'Hidden'], array_column($this->fetch(self::PAGE_WITHOUT_CONTENT, 'MISS')['categories'], 'title'));
    }

    #[Test]
    public function aScheduledCategoryExpiresAPageWithoutContentWhenItStarts(): void
    {
        $this->moveClockTo(1924992000 - 3600);
        self::assertSame(['Sport'], array_column($this->warm(self::PAGE_WITHOUT_CONTENT)['categories'], 'title'));

        $this->moveClockTo(1924992000 + 60);

        self::assertSame(['Sport', 'Scheduled'], array_column($this->fetch(self::PAGE_WITHOUT_CONTENT, 'MISS')['categories'], 'title'));
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $commands
     */
    private function process(array $data, array $commands = []): DataHandler
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);

        return $dataHandler;
    }
}
