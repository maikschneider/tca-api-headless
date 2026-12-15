<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * An edit in the backend (through DataHandler) flushes every cached response
 * it changes: the next request is a MISS that shows the edit.
 */
final class InvalidationTest extends AbstractCacheTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_composition', 'tt_content_composition', 'pages_navigation'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function creatingContentFlushesItsPage(): void
    {
        $this->warm('/_api/headless_pages/4');

        $this->process(['tt_content' => ['NEW1' => ['pid' => 4, 'CType' => 'header', 'header' => 'New content', 'colPos' => 0]]]);

        self::assertContains('New content', self::headersIn($this->fetch('/_api/headless_pages/4', 'MISS')));
    }

    #[Test]
    public function movingContentFlushesTheOldAndTheNewPage(): void
    {
        $this->warm('/_api/headless_pages/4');
        $this->warm('/_api/headless_pages/5');

        $this->process([], ['tt_content' => [201 => ['move' => 5]]]);

        self::assertNotContains('First in main', self::headersIn($this->fetch('/_api/headless_pages/4', 'MISS')));
        self::assertContains('First in main', self::headersIn($this->fetch('/_api/headless_pages/5', 'MISS')));
    }

    #[Test]
    public function deletingContentFlushesItsPage(): void
    {
        $this->warm('/_api/headless_pages/4');

        $this->process([], ['tt_content' => [200 => ['delete' => 1]]]);

        self::assertNotContains('Second in main', self::headersIn($this->fetch('/_api/headless_pages/4', 'MISS')));
    }

    #[Test]
    public function hidingContentFlushesItsPage(): void
    {
        $this->warm('/_api/headless_pages/4');

        $this->process(['tt_content' => [200 => ['hidden' => 1]]]);

        self::assertNotContains('Second in main', self::headersIn($this->fetch('/_api/headless_pages/4', 'MISS')));
    }

    #[Test]
    public function editingTheSeoFieldsOfAPageFlushesIt(): void
    {
        $this->warm('/_api/headless_pages/4');

        $this->process(['pages' => [4 => ['description' => 'Edited description']]]);

        self::assertSame('Edited description', $this->fetch('/_api/headless_pages/4', 'MISS')['description']);
    }

    #[Test]
    public function unhidingContentReferencedByAShortcutFlushesThePage(): void
    {
        $this->importReferencedContent();
        self::assertNotContains('Hidden shared', $this->sharedHeaders($this->warm('/_api/headless_pages/900')));

        $this->process(['tt_content' => [911 => ['hidden' => 0]]]);

        self::assertContains('Hidden shared', $this->sharedHeaders($this->fetch('/_api/headless_pages/900', 'MISS')));
    }

    #[Test]
    public function editingATranslationOfContentReferencedByAShortcutFlushesTheTranslatedPage(): void
    {
        $this->importReferencedContent();
        self::assertSame(['Geteilter Text'], $this->sharedHeaders($this->warm('/de/_api/headless_pages/900'), 'Geteilt'));

        $this->process(['tt_content' => [961 => ['header' => 'Geänderter Text']]]);

        self::assertSame(['Geänderter Text'], $this->sharedHeaders($this->fetch('/de/_api/headless_pages/900', 'MISS'), 'Geteilt'));
    }

    #[Test]
    public function editingTheMediaOfAPageFlushesIt(): void
    {
        foreach (['sys_file_storage', 'sys_file', 'sys_file_metadata', 'PageProperties/pages'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        self::assertSame('Landscape', $this->warm('/_api/headless_pages/8600')['media'][0]['metadata']['alternative']);

        $this->process(['sys_file_reference' => [8600 => ['alternative' => 'Edited']]]);

        self::assertSame('Edited', $this->fetch('/_api/headless_pages/8600', 'MISS')['media'][0]['metadata']['alternative']);
    }

    #[Test]
    public function editingTheMetadataOfAnImageFlushesThePagesThatShowIt(): void
    {
        foreach (['sys_file_storage', 'sys_file', 'sys_file_metadata', 'PageProperties/pages'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        self::assertNull($this->warm('/_api/headless_pages/8600')['media'][0]['metadata']['description']);

        $this->process(['sys_file_metadata' => [8503 => ['description' => 'Edited']]]);

        self::assertSame('Edited', $this->fetch('/_api/headless_pages/8600', 'MISS')['media'][0]['metadata']['description']);
    }

    #[Test]
    public function translatingTheMetadataOfAnImageFlushesTheTranslatedPagesThatShowIt(): void
    {
        foreach (['sys_file_storage', 'sys_file', 'sys_file_metadata', 'PageProperties/pages'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        self::assertNull($this->warm('/de/_api/headless_pages/8600')['media'][0]['metadata']['description']);

        $this->process(['sys_file_metadata' => ['NEW1' => ['pid' => 0, 'file' => 8503, 'sys_language_uid' => 1, 'l10n_parent' => 8503, 'description' => 'Übersetzt']]]);

        self::assertSame('Übersetzt', $this->fetch('/de/_api/headless_pages/8600', 'MISS')['media'][0]['metadata']['description']);
    }

    #[Test]
    public function changingTheLayoutOfTheSubpagesOfAnAncestorFlushesAPage(): void
    {
        self::assertSame('pagets__twoColumns', $this->warm('/_api/headless_pages/6')['backend_layout']);

        $this->process(['pages' => [5 => ['backend_layout_next_level' => 'pagets__numbered']]]);

        $page = $this->fetch('/_api/headless_pages/6', 'MISS');
        self::assertSame('pagets__numbered', $page['backend_layout']);
        self::assertSame([0], array_keys($page['regions']));
    }

    #[Test]
    public function changingTheLayoutOfAPageFlushesIt(): void
    {
        self::assertSame(['content', 'aside', 'right'], array_keys($this->warm('/_api/headless_pages/6')['regions']));

        $this->process(['pages' => [6 => ['backend_layout' => 'pagets__numbered']]]);

        self::assertSame([0], array_keys($this->fetch('/_api/headless_pages/6', 'MISS')['regions']));
    }

    #[Test]
    public function hidingAPageInMenusFlushesTheNavigation(): void
    {
        self::assertContains('Products', self::childTitles($this->warm('/_api/headless_navigation/70')));

        $this->process(['pages' => [71 => ['nav_hide' => 1]]]);

        self::assertNotContains('Products', self::childTitles($this->fetch('/_api/headless_navigation/70', 'MISS')));
    }

    #[Test]
    public function hidingAnUntranslatedPageInALanguageFlushesIt(): void
    {
        // Italian falls back to the default language.
        $this->warm('/it/_api/headless_pages/4');

        $this->process(['pages' => [4 => ['l18n_cfg' => 2]]]);

        self::assertSame(404, $this->request('http://localhost/it/_api/headless_pages/4')->getStatusCode());
    }

    #[Test]
    public function editingAPageTranslationFlushesIt(): void
    {
        $this->warm('/de/_api/headless_pages/4');

        $this->process(['pages' => [22 => ['title' => 'Bearbeitet']]]);

        self::assertSame('Bearbeitet', $this->fetch('/de/_api/headless_pages/4', 'MISS')['title']);
    }

    #[Test]
    public function editingAContentTranslationFlushesItsPage(): void
    {
        $this->warm('/de/_api/headless_pages/4');

        $this->process(['tt_content' => [211 => ['header' => 'Bearbeiteter Inhalt']]]);

        self::assertContains('Bearbeiteter Inhalt', self::headersIn($this->fetch('/de/_api/headless_pages/4', 'MISS')));
    }

    #[Test]
    public function creatingAPageFlushesTheNavigationAndTheLookup(): void
    {
        $this->warm('/_api/headless_navigation/70');
        self::assertSame([], self::memberUids($this->warm('/_api/headless_pages?path=/navigation/new')));

        $uid = $this->process(['pages' => ['NEW1' => ['pid' => 70, 'title' => 'New page', 'slug' => '/navigation/new', 'doktype' => 1, 'hidden' => 0]]])['NEW1'];

        self::assertContains('New page', self::childTitles($this->fetch('/_api/headless_navigation/70', 'MISS')));
        self::assertSame([$uid], self::memberUids($this->fetch('/_api/headless_pages?path=/navigation/new', 'MISS')));
    }

    #[Test]
    public function movingAPageFlushesTheNavigation(): void
    {
        $this->warm('/_api/headless_navigation/70');

        $this->process([], ['pages' => [73 => ['move' => 71]]]);

        $navigation = $this->fetch('/_api/headless_navigation/70', 'MISS');
        self::assertNotContains('External', self::childTitles($navigation));
        self::assertContains('External', self::childTitles($navigation['children'][0]));
    }

    #[Test]
    public function movingTheCurrentPageFlushesTheNavigationWithIt(): void
    {
        // Page 78 is not in the navigation: its parent is hidden in menus.
        self::assertTrue($this->warm('/_api/headless_navigation/70?current=78')['children'][0]['active']);

        $this->process([], ['pages' => [78 => ['move' => 85]]]);

        $navigation = $this->fetch('/_api/headless_navigation/70?current=78', 'MISS');
        self::assertFalse($navigation['children'][0]['active']);
        self::assertSame(['English only'], array_column(array_filter($navigation['children'], static fn (array $entry): bool => $entry['active']), 'title'));
    }

    #[Test]
    public function hidingAPageFlushesTheNavigationAndTheLookup(): void
    {
        $this->warm('/_api/headless_navigation/70');
        self::assertSame([71], self::memberUids($this->warm('/_api/headless_pages?path=/navigation/products')));

        $this->process(['pages' => [71 => ['hidden' => 1]]]);

        self::assertNotContains('Products', self::childTitles($this->fetch('/_api/headless_navigation/70', 'MISS')));
        self::assertSame([], self::memberUids($this->fetch('/_api/headless_pages?path=/navigation/products', 'MISS')));
    }

    #[Test]
    public function editingTheTargetOfAShortcutFlushesTheNavigationAndThePage(): void
    {
        // Shortcut 72 leads to page 4, outside the navigation tree.
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['shortcut' => 4], ['uid' => 72]);
        self::assertSame('http://localhost/composed', $this->warm('/_api/headless_navigation/70')['children'][1]['target']['url']);
        $this->warm('/_api/headless_pages/72');

        $this->process(['pages' => [4 => ['slug' => '/composed-elsewhere']]]);

        self::assertSame('http://localhost/composed-elsewhere', $this->fetch('/_api/headless_navigation/70', 'MISS')['children'][1]['target']['url']);
        self::assertSame('http://localhost/composed-elsewhere', $this->fetch('/_api/headless_pages/72', 'MISS')['target']['url']);
    }

    #[Test]
    public function editingTheErrorPageFlushesUnknownPaths(): void
    {
        $this->importErrorPage();
        self::assertSame(['Page not found'], self::headersIn($this->warm('/_api/headless_pages?path=/missing')['errorPage']));

        $this->process(['tt_content' => [2000 => ['header' => 'Edited error']]]);

        self::assertSame(['Edited error'], self::headersIn($this->fetch('/_api/headless_pages?path=/missing', 'MISS')['errorPage']));
    }

    #[Test]
    public function hidingTheErrorPageFlushesUnknownPaths(): void
    {
        $this->importErrorPage();
        self::assertArrayHasKey('errorPage', $this->warm('/_api/headless_pages?path=/missing'));

        $this->process(['pages' => [2000 => ['hidden' => 1]]]);

        self::assertArrayNotHasKey('errorPage', $this->fetch('/_api/headless_pages?path=/missing', 'MISS'));
    }

    private function importErrorPage(): void
    {
        foreach (['pages_error', 'tt_content_error'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     * @param array<string, array<int, array<string, mixed>>> $commands
     * @return array<string, int> uids of the new records by their NEW id
     */
    private function process(array $data, array $commands = []): array
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, $commands);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        self::assertSame([], $dataHandler->errorLog);

        return $dataHandler->substNEWwithIDs;
    }
}
