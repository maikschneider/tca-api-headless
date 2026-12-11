<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * A cached response expires when one of the records it is built from starts or
 * ends, including records not visible yet: it is served from the cache until
 * then and built anew right after. The scheduled fixtures start at self::AT,
 * before the cache backend's upper expiry bound of 2038.
 */
final class ScheduledVisibilityTest extends AbstractCacheTestCase
{
    /** 2030-01-01 */
    private const AT = 1893456000;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_composition', 'tt_content_composition', 'pages_navigation', 'pages_access'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        $this->update('tt_content', 209, ['starttime' => self::AT]);
        $this->update('pages', 82, ['starttime' => self::AT]);
        $this->update('pages', 409, ['starttime' => self::AT]);
        // An hour before the transitions, well within the default cache lifetime of a day.
        $this->moveClockTo(self::AT - 3600);
    }

    #[Test]
    public function aPageExpiresWhenItsContentStarts(): void
    {
        self::assertNotContains('Scheduled', self::headersIn($this->warm('/_api/headless_pages/4')));

        $this->moveClockTo(self::AT - 60);
        self::assertNotContains('Scheduled', self::headersIn($this->fetch('/_api/headless_pages/4', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertContains('Scheduled', self::headersIn($this->fetch('/_api/headless_pages/4', 'MISS')));
    }

    #[Test]
    public function aPageExpiresWhenItsContentEnds(): void
    {
        $this->update('tt_content', 201, ['endtime' => self::AT]);
        $this->update('tt_content', 209, ['starttime' => self::AT + 7200]);
        self::assertContains('First in main', self::headersIn($this->warm('/_api/headless_pages/4')));

        $this->moveClockTo(self::AT - 60);
        self::assertContains('First in main', self::headersIn($this->fetch('/_api/headless_pages/4', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertNotContains('First in main', self::headersIn($this->fetch('/_api/headless_pages/4', 'MISS')));
    }

    #[Test]
    public function aTranslatedPageExpiresWhenATranslationOfItsContentStarts(): void
    {
        $this->update('tt_content', 211, ['starttime' => self::AT]);
        // Only the translation starts at self::AT.
        $this->update('tt_content', 209, ['starttime' => self::AT + 7200]);
        self::assertNotContains('Zweiter im Hauptbereich', self::headersIn($this->warm('/de/_api/headless_pages/4')));

        $this->moveClockTo(self::AT - 60);
        self::assertNotContains('Zweiter im Hauptbereich', self::headersIn($this->fetch('/de/_api/headless_pages/4', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertContains('Zweiter im Hauptbereich', self::headersIn($this->fetch('/de/_api/headless_pages/4', 'MISS')));
    }

    #[Test]
    public function aPageExpiresWhenItsTranslationEndsInALanguageWithoutFallback(): void
    {
        // French (free mode) has no fallback: without the translation, the frontend serves no page.
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
            'uid' => 490, 'pid' => 1, 'title' => 'Composé', 'slug' => '/compose', 'doktype' => 1,
            'sys_language_uid' => 2, 'l10n_parent' => 4, 'endtime' => self::AT,
        ]);
        self::assertSame('Composé', $this->warm('/fr/_api/headless_pages/4')['title']);

        $this->moveClockTo(self::AT - 60);
        self::assertSame('Composé', $this->fetch('/fr/_api/headless_pages/4', 'HIT')['title']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(404, $this->request('http://localhost/fr/_api/headless_pages/4')->getStatusCode());
    }

    #[Test]
    public function aNavigationExpiresWhenASubpageStarts(): void
    {
        self::assertNotContains('Scheduled', self::childTitles($this->warm('/_api/headless_navigation/70')));

        $this->moveClockTo(self::AT - 60);
        self::assertNotContains('Scheduled', self::childTitles($this->fetch('/_api/headless_navigation/70', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertContains('Scheduled', self::childTitles($this->fetch('/_api/headless_navigation/70', 'MISS')));
    }

    #[Test]
    public function aNavigationExpiresWhenASubpageEnds(): void
    {
        $this->update('pages', 74, ['endtime' => self::AT]);
        $this->update('pages', 82, ['starttime' => self::AT + 7200]);
        $navigation = $this->warm('/_api/headless_navigation/70');
        self::assertSame(['Product A'], self::childTitles($navigation['children'][0]));

        $this->moveClockTo(self::AT - 60);
        self::assertSame($navigation, $this->fetch('/_api/headless_navigation/70', 'HIT'));

        $this->moveClockTo(self::AT + 60);
        self::assertSame([], self::childTitles($this->fetch('/_api/headless_navigation/70', 'MISS')['children'][0]));
    }

    #[Test]
    public function aNavigationExpiresWhenItsCurrentPageStarts(): void
    {
        // Page 78 is below the navigation of page 71, but not in it: its parent is hidden in menus.
        $this->update('pages', 78, ['starttime' => self::AT]);
        $path = '/_api/headless_navigation/71?current=78';
        self::assertFalse($this->warm($path)['active']);

        $this->moveClockTo(self::AT - 60);
        self::assertFalse($this->fetch($path, 'HIT')['active']);

        $this->moveClockTo(self::AT + 60);
        self::assertTrue($this->fetch($path, 'MISS')['active']);
    }

    #[Test]
    public function aLookupExpiresWhenThePageStarts(): void
    {
        self::assertSame([], self::memberUids($this->warm('/_api/headless_pages?path=/navigation/scheduled')));

        $this->moveClockTo(self::AT - 60);
        self::assertSame([], self::memberUids($this->fetch('/_api/headless_pages?path=/navigation/scheduled', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertSame([82], self::memberUids($this->fetch('/_api/headless_pages?path=/navigation/scheduled', 'MISS')));
    }

    #[Test]
    public function aLookupExpiresWhenAnAncestorThatExtendsToSubpagesStarts(): void
    {
        self::assertSame([], self::memberUids($this->warm('/_api/headless_pages?path=/access/scheduled-section/page')));

        $this->moveClockTo(self::AT - 60);
        self::assertSame([], self::memberUids($this->fetch('/_api/headless_pages?path=/access/scheduled-section/page', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertSame([419], self::memberUids($this->fetch('/_api/headless_pages?path=/access/scheduled-section/page', 'MISS')));
    }

    #[Test]
    public function aResponseWithoutScheduledRecordsKeepsTheDefaultLifetime(): void
    {
        $this->warm('/_api/headless_pages/2');

        $this->moveClockTo(self::AT + 60);
        $this->fetch('/_api/headless_pages/2', 'HIT');
    }

    #[Test]
    public function aPageExpiresWhenAnAncestorInItsBreadcrumbsStarts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_breadcrumbs.csv');
        $this->update('pages', 704, ['starttime' => self::AT]);
        $titles = fn (array $page): array => array_column($page['breadcrumbs'], 'title');

        self::assertNotContains('Scheduled', $titles($this->warm('/_api/headless_pages/708')));

        $this->moveClockTo(self::AT - 60);
        self::assertNotContains('Scheduled', $titles($this->fetch('/_api/headless_pages/708', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertContains('Scheduled', $titles($this->fetch('/_api/headless_pages/708', 'MISS')));
    }

    #[Test]
    public function aPageExpiresWhenATranslationOfItStarts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_languages.csv');
        $this->update('pages', 850, ['starttime' => self::AT]);
        $isAvailableInGerman = fn (array $page): bool => array_column($page['languages'], 'available', 'languageId')[1];

        self::assertFalse($isAvailableInGerman($this->warm('/_api/headless_pages/800')));

        $this->moveClockTo(self::AT - 60);
        self::assertFalse($isAvailableInGerman($this->fetch('/_api/headless_pages/800', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertTrue($isAvailableInGerman($this->fetch('/_api/headless_pages/800', 'MISS')));
    }

    #[Test]
    public function aNavigationExpiresWhenTheTargetOfAShortcutStarts(): void
    {
        // Shortcut 72 leads to page 4, outside the navigation tree, which has no other transition.
        $this->update('pages', 72, ['shortcut' => 4]);
        $this->update('pages', 82, ['starttime' => 0]);
        $this->update('pages', 4, ['starttime' => self::AT]);

        self::assertNull($this->warm('/_api/headless_navigation/70')['children'][1]['target']);

        $this->moveClockTo(self::AT - 60);
        self::assertNull($this->fetch('/_api/headless_navigation/70', 'HIT')['children'][1]['target']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(4, $this->fetch('/_api/headless_navigation/70', 'MISS')['children'][1]['target']['uid']);
    }

    #[Test]
    public function aShortcutPageExpiresWhenItsTargetStarts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_shortcuts.csv');
        $this->update('pages', 1510, ['starttime' => self::AT]);

        self::assertNull($this->warm('/_api/headless_pages/1501')['target']);

        $this->moveClockTo(self::AT - 60);
        self::assertNull($this->fetch('/_api/headless_pages/1501', 'HIT')['target']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(1510, $this->fetch('/_api/headless_pages/1501', 'MISS')['target']['uid']);
    }

    #[Test]
    public function aShortcutPageExpiresWhenTheTargetOfAChainedShortcutStarts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_shortcuts.csv');
        $this->update('pages', 1510, ['starttime' => self::AT]);

        self::assertNull($this->warm('/_api/headless_pages/1505')['target']);

        $this->moveClockTo(self::AT - 60);
        self::assertNull($this->fetch('/_api/headless_pages/1505', 'HIT')['target']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(1510, $this->fetch('/_api/headless_pages/1505', 'MISS')['target']['uid']);
    }

    #[Test]
    public function aShortcutPageExpiresWhenTheTargetOfAShortcutSubpageStarts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_shortcuts.csv');
        $this->update('pages', 1522, ['doktype' => 4, 'shortcut' => 1510]);
        $this->update('pages', 1510, ['starttime' => self::AT]);

        self::assertSame(1523, $this->warm('/_api/headless_pages/1502')['target']['uid']);

        $this->moveClockTo(self::AT - 60);
        self::assertSame(1523, $this->fetch('/_api/headless_pages/1502', 'HIT')['target']['uid']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(1510, $this->fetch('/_api/headless_pages/1502', 'MISS')['target']['uid']);
    }

    #[Test]
    public function aShortcutPageExpiresWhenThePageOfALinkInTheChainStarts(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('TYPO3 13 does not follow link pages from shortcuts.');
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_shortcuts.csv');
        $this->update('pages', 1510, ['starttime' => self::AT]);
        // A shortcut to link page 1516, and one to its first subpage, link page 1522; both link to 1510.
        $this->update('pages', 1501, ['shortcut' => 1516]);
        $this->update('pages', 1516, ['doktype' => 3, 'link' => 't3://page?uid=1510']);
        $this->update('pages', 1522, ['doktype' => 3, 'link' => 't3://page?uid=1510']);

        self::assertNull($this->warm('/_api/headless_pages/1501')['target']);
        self::assertSame(1523, $this->warm('/_api/headless_pages/1502')['target']['uid']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(1510, $this->fetch('/_api/headless_pages/1501', 'MISS')['target']['uid']);
        self::assertSame(1510, $this->fetch('/_api/headless_pages/1502', 'MISS')['target']['uid']);
    }

    #[Test]
    public function aShortcutPageExpiresWhenTheTargetOfATranslatedLinkSubpageStarts(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('TYPO3 13 does not follow link pages from shortcuts.');
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_shortcuts.csv');
        $this->update('pages', 1510, ['starttime' => self::AT]);
        // In German, the first subpage of 1502 is a translation that links to 1510.
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->insert('pages', ['uid' => 1552, 'pid' => 1500, 'title' => 'Zur ersten Unterseite', 'slug' => '/verknuepfungen/zur-ersten-unterseite', 'doktype' => 4, 'shortcut_mode' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 1502]);
        $pages->insert('pages', ['uid' => 1572, 'pid' => 1502, 'title' => 'Verweis', 'slug' => '/verknuepfungen/zur-ersten-unterseite/verweis', 'doktype' => 3, 'link' => 't3://page?uid=1510', 'sys_language_uid' => 1, 'l10n_parent' => 1522]);

        self::assertNull($this->warm('/de/_api/headless_pages/1502')['target']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(1510, $this->fetch('/de/_api/headless_pages/1502', 'MISS')['target']['uid']);
    }

    #[Test]
    public function aShortcutPageExpiresWhenAnEarlierSubpageStarts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_shortcuts.csv');
        $this->update('pages', 1522, ['starttime' => self::AT]);

        self::assertSame(1523, $this->warm('/_api/headless_pages/1502')['target']['uid']);

        $this->moveClockTo(self::AT - 60);
        self::assertSame(1523, $this->fetch('/_api/headless_pages/1502', 'HIT')['target']['uid']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(1522, $this->fetch('/_api/headless_pages/1502', 'MISS')['target']['uid']);
    }

    #[Test]
    public function aPageExpiresWhenContentReferencedByAShortcutStarts(): void
    {
        $this->importReferencedContent();
        $this->update('tt_content', 917, ['starttime' => self::AT]);

        self::assertNotContains('Scheduled shared', $this->sharedHeaders($this->warm('/_api/headless_pages/900')));

        $this->moveClockTo(self::AT - 60);
        self::assertNotContains('Scheduled shared', $this->sharedHeaders($this->fetch('/_api/headless_pages/900', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertContains('Scheduled shared', $this->sharedHeaders($this->fetch('/_api/headless_pages/900', 'MISS')));
    }

    #[Test]
    public function aPageExpiresWhenThePageOfContentReferencedByAShortcutStarts(): void
    {
        $this->importReferencedContent();
        $this->update('pages', 908, ['starttime' => self::AT]);

        self::assertNotContains('Translated for members', $this->sharedHeaders($this->warm('/_api/headless_pages/900')));

        $this->moveClockTo(self::AT - 60);
        self::assertNotContains('Translated for members', $this->sharedHeaders($this->fetch('/_api/headless_pages/900', 'HIT')));

        $this->moveClockTo(self::AT + 60);
        self::assertContains('Translated for members', $this->sharedHeaders($this->fetch('/_api/headless_pages/900', 'MISS')));
    }

    #[Test]
    public function anUnknownPathExpiresWhenTheErrorPageStarts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_error.csv');
        $this->update('pages', 2000, ['starttime' => self::AT]);
        self::assertArrayNotHasKey('errorPage', $this->warm('/_api/headless_pages?path=/missing'));

        $this->moveClockTo(self::AT - 60);
        self::assertArrayNotHasKey('errorPage', $this->fetch('/_api/headless_pages?path=/missing', 'HIT'));

        $this->moveClockTo(self::AT + 60);
        self::assertSame(2000, $this->fetch('/_api/headless_pages?path=/missing', 'MISS')['errorPage']['uid']);
    }

    #[Test]
    public function anUnknownPathExpiresWhenContentOfTheErrorPageStarts(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_error.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content_error.csv');
        $this->update('tt_content', 2000, ['starttime' => self::AT]);
        self::assertSame([], self::headersIn($this->warm('/_api/headless_pages?path=/missing')['errorPage']));

        $this->moveClockTo(self::AT + 60);
        self::assertSame(['Page not found'], self::headersIn($this->fetch('/_api/headless_pages?path=/missing', 'MISS')['errorPage']));
    }

    /**
     * @param array<string, mixed> $values
     */
    private function update(string $table, int $uid, array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $values, ['uid' => $uid]);
    }
}
