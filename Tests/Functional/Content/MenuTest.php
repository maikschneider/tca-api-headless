<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Composition\ContentMenus;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * The menu content elements on page 6000 (Fixtures/Menu/menus.csv) and what
 * their items carry; which pages they select is compared with the frontend
 * in MenuParityTest.
 */
final class MenuTest extends AbstractApiTestCase
{
    /** 2030-01-01, a day after the last change of "Alpha". */
    private const NOW = 1893456000;

    private const PAGE = '/_api/headless_pages/6000';

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Menu/menus.csv');
        $this->moveClockTo(self::NOW);
    }

    #[Test]
    public function everyCoreMenuTypeIsDeliveredWithItsMenuAsTheContractDescribes(): void
    {
        $response = $this->request('http://localhost' . self::PAGE);

        self::assertMatchesSchema($this->openApiDocument('main'), 'HeadlessPagesRead', $response);
        $menus = array_column($this->json($response)['regions']['main'], 'CType');
        self::assertSame(array_keys(ContentMenus::TYPES), array_values(array_intersect(array_keys(ContentMenus::TYPES), $menus)));
    }

    #[Test]
    public function pagesCarryTheirTitlesUrlAndTarget(): void
    {
        $menu = $this->menu('Pages');

        self::assertSame(['uid' => 6002, 'title' => 'Beta', 'nav_title' => 'Beta nav', 'doktype' => 1, 'url' => 'http://localhost/menus/beta'], $menu[0]);
        self::assertSame(['uid' => 6001, 'url' => 'http://localhost/menus/alpha'], $menu[2]['target']);
        self::assertSame([6002, 6001, 6007, 6008], array_column($menu, 'uid'));
    }

    #[Test]
    public function anAbstractMenuCarriesTheAbstractInTheRequestLanguage(): void
    {
        self::assertSame('About alpha', $this->menu('Abstracts')[0]['abstract']);
        self::assertSame('Über Alpha', $this->menu('Abstracts', '/de')[0]['abstract']);
        self::assertSame('', $this->menu('Abstracts')[1]['abstract']);
    }

    #[Test]
    public function aSitemapCarriesSevenLevelsOfSubpages(): void
    {
        $alpha = $this->menu('Sitemap')[1]['children'][0];

        self::assertSame('Alpha', $alpha['title']);
        self::assertSame(['Alpha child'], array_column($alpha['children'], 'title'));
        self::assertSame(['Alpha grandchild'], array_column($alpha['children'][0]['children'], 'title'));
        self::assertSame([], $alpha['children'][0]['children'][0]['children']);
        self::assertSame(['Alpha child', 'In folder'], array_column($this->menu('Sitemap of alpha'), 'title'));
    }

    #[Test]
    public function aSitemapEndsAfterSevenLevels(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        for ($level = 1; $level <= 8; $level++) {
            $connection->insert('pages', ['uid' => 6200 + $level, 'pid' => $level === 1 ? 6010 : 6199 + $level, 'title' => 'Level ' . $level, 'slug' => '/menus/old/' . $level, 'doktype' => 1]);
        }
        $connection->update('tt_content', ['pages' => '6010'], ['uid' => 6104]);

        $titles = [];
        for ($items = $this->menu('Sitemap of alpha'); $items !== []; $items = $items[0]['children']) {
            $titles[] = $items[0]['title'];
        }

        self::assertSame(['Level 1', 'Level 2', 'Level 3', 'Level 4', 'Level 5', 'Level 6', 'Level 7'], $titles);
    }

    #[Test]
    public function aSectionMenuCarriesTheSectionsOfItsPages(): void
    {
        $menu = $this->menu('Sections of subpages');

        self::assertSame([
            ['uid' => 6120, 'CType' => 'text', 'header' => 'Alpha section'],
            ['uid' => 6122, 'CType' => 'text', 'header' => 'Alpha untranslated section'],
            ['uid' => 6142, 'CType' => 'text', 'header' => 'Other category'],
        ], $menu[0]['sections']);
        self::assertSame([['uid' => 6120, 'CType' => 'text', 'header' => 'Alpha Abschnitt']], $this->menu('Sections of subpages', '/de')[0]['sections']);
        // Without selected pages: the current page.
        self::assertSame([6000], array_column($this->menu('Sections'), 'uid'));
        self::assertSame(['Pages', 'Sections'], array_column($this->menu('Sections')[0]['sections'], 'header'));
    }

    #[Test]
    public function aSectionMenuWithoutSelectedPagesShowsTheCurrentPageHiddenInMenus(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['nav_hide' => 1], ['uid' => 6000]);

        self::assertSame([6000], array_column($this->menu('Sections'), 'uid'));
    }

    #[Test]
    public function aSectionMenuWithoutSelectedPagesShowsThePageTheCurrentPageTakesItsContentFrom(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['content_from_pid' => 6002], ['uid' => 6000]);

        $menu = $this->menu('Sections');

        self::assertSame([6002], array_column($menu, 'uid'));
        self::assertSame(['Beta section'], array_column($menu[0]['sections'], 'header'));
    }

    #[Test]
    public function recentlyUpdatedPagesAreTheTenLatestChangedInTheLastSevenDays(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        for ($i = 1; $i <= 12; $i++) {
            $connection->insert('pages', ['uid' => 6200 + $i, 'pid' => 6000, 'title' => 'Recent ' . $i, 'slug' => '/menus/recent-' . $i, 'doktype' => 1, 'SYS_LASTCHANGED' => self::NOW - $i * 60]);
        }

        self::assertSame(array_map(static fn (int $i): string => 'Recent ' . $i, range(1, 10)), array_column($this->menu('Recently updated'), 'title'));
    }

    #[Test]
    public function relatedPagesAreTheFirstTenByTitle(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        for ($i = 1; $i <= 12; $i++) {
            $connection->insert('pages', ['uid' => 6200 + $i, 'pid' => 6000, 'title' => sprintf('Related %02d', $i), 'slug' => '/menus/related-' . $i, 'doktype' => 1, 'keywords' => 'wheel']);
        }

        self::assertSame(['Alpha', 'Beta', 'In folder', 'Old', 'Related 01', 'Related 02', 'Related 03', 'Related 04', 'Related 05', 'Related 06'], array_column($this->menu('Related'), 'title'));
    }

    #[Test]
    public function categorizedContentLinksThePagesOfTheContentElements(): void
    {
        self::assertSame([
            ['uid' => 6191, 'CType' => 'text', 'header' => 'Below a hidden page', 'url' => 'http://localhost/menus/hidden/below-hidden'],
            ['uid' => 6130, 'CType' => 'text', 'header' => 'Beta section', 'url' => 'http://localhost/menus/beta'],
            ['uid' => 6120, 'CType' => 'text', 'header' => 'Alpha section', 'url' => 'http://localhost/menus/alpha'],
        ], $this->menu('Categorized content'));
    }

    #[Test]
    public function aShortcutToAMenuDeliversTheMenu(): void
    {
        $page = $this->json($this->request('http://localhost' . self::PAGE));
        $shortcut = array_values(array_filter($page['regions']['main'], static fn (array $content): bool => $content['header'] === 'Shortcut to a menu'))[0];

        self::assertSame($this->menu('Pages'), $shortcut['records'][0]['menu']);
    }

    #[Test]
    public function menusOfPagesOfAnotherSiteAreEmpty(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['pages' => '11'], ['uid' => 6100]);
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update('tt_content', ['pages' => '10'], ['uid' => 6101]);

        self::assertSame([], $this->menu('Pages'));
        self::assertSame([], $this->menu('Subpages'));
    }

    #[Test]
    public function menuContentTypesOutsideTheCoreStayOutsideTheCatalog(): void
    {
        $page = $this->json($this->request('http://localhost' . self::PAGE));
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertNotContains('menu_custom', array_column($page['regions']['main'], 'CType'));
        self::assertArrayNotHasKey('menu_custom', $schemas['HeadlessContentRead']['discriminator']['mapping']);
        self::assertNotContains('menu_custom', $schemas['HeadlessContentFallbackRead']['properties']['CType']['enum']);
    }

    #[Test]
    public function theContractTypesTheMenuOfEachMenuType(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];
        $mapping = $schemas['HeadlessContentRead']['discriminator']['mapping'];

        foreach (ContentMenus::TYPES as $type => $kind) {
            $schema = $schemas[substr($mapping[$type], \strlen('#/components/schemas/'))];
            self::assertContains('menu', $schema['required'], $type);
            self::assertSame('#/components/schemas/HeadlessMenu' . $kind, $schema['properties']['menu']['items']['$ref'], $type);
        }
        self::assertSame(['uid', 'title', 'nav_title', 'doktype', 'url', 'children'], $schemas['HeadlessMenuSitemapPage']['required']);
        self::assertSame('#/components/schemas/HeadlessMenuSection', $schemas['HeadlessMenuSectionPage']['properties']['sections']['items']['$ref']);
    }

    /**
     * @return list<array<string, mixed>> the menu of the content element with header $header on page 6000
     */
    private function menu(string $header, string $language = ''): array
    {
        $page = $this->json($this->request('http://localhost' . $language . self::PAGE));
        foreach ($page['regions']['main'] as $content) {
            if ($content['header'] === $header) {
                return $content['menu'];
            }
        }
        self::fail('No content element "' . $header . '" on page 6000.');
    }
}
