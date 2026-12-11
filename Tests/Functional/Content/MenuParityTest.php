<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Composition\ContentMenus;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Compares the menus of the menu content elements on page 6000
 * (Fixtures/Menu/menus.csv) with the menus the frontend renders for them with
 * fluid_styled_content's configuration (Fixtures/TypoScript/menus.typoscript):
 * the same pages and content elements, linked to the same URLs, in the same
 * order, per language and frontend user.
 */
final class MenuParityTest extends AbstractApiTestCase
{
    /** 2030-01-01, a day after the last change of "Alpha". */
    private const NOW = 1893456000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Menu/menus.csv');
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/menus.typoscript']);
        $this->moveClockTo(self::NOW);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function audiences(): array
    {
        return [
            'English, anonymous' => ['', 0],
            'English, member' => ['', 1],
            'German, anonymous' => ['/de', 0],
            'German, member' => ['/de', 1],
            // Free mode with the default language as fallback: the page is served in English.
            'Spanish, anonymous' => ['/es', 0],
            // Fallback mode: untranslated pages and content in English.
            'Italian, anonymous' => ['/it', 0],
        ];
    }

    #[Test]
    #[DataProvider('audiences')]
    public function menusLinkWhatTheFrontendLinks(string $language, int $frontendUser): void
    {
        $context = $frontendUser > 0 ? (new InternalRequestContext())->withFrontendUserId($frontendUser) : new InternalRequestContext();
        $html = (string)$this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $language . '/?id=6000'), $context)->getBody();
        $page = $this->json($this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $language . '/_api/headless_pages/6000'), $context));

        $frontend = self::frontendMenus($html);
        $menus = [];
        foreach ($page['regions']['main'] as $content) {
            if (ContentMenus::isMenu($content['CType'])) {
                $menus[$content['uid']] = self::linked($content['menu']);
            }
        }

        self::assertCount(\count(ContentMenus::TYPES), $menus);
        foreach ($menus as $uid => $menu) {
            self::assertSame($frontend[$uid] ?? null, $menu, 'Menu ' . $uid);
            self::assertNotSame([], $menu, 'Empty menu ' . $uid);
        }
    }

    /**
     * API menu items as {uid, url, sections, children}; link pages and shortcuts link their target.
     *
     * @param list<array<string, mixed>> $items
     * @return list<array<string, mixed>>
     */
    private static function linked(array $items): array
    {
        return array_map(static fn (array $item): array => [
            'uid' => $item['uid'],
            'url' => \array_key_exists('target', $item) ? $item['target']['url'] ?? null : $item['url'],
            'sections' => array_column($item['sections'] ?? [], 'uid'),
            'children' => self::linked($item['children'] ?? []),
        ], $items);
    }

    /**
     * The linked items of the frontend menus, by uid of the content element.
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private static function frontendMenus(string $html): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);

        $menus = [];
        foreach ($xpath->query('//div[@class="menu"]') ?: [] as $menu) {
            if ($menu instanceof \DOMElement) {
                $menus[(int)$menu->getAttribute('data-uid')] = self::frontendItems($xpath, $menu);
            }
        }

        return $menus;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function frontendItems(\DOMXPath $xpath, \DOMElement $parent): array
    {
        $items = [];
        foreach ($xpath->query('./ul/li', $parent) ?: [] as $item) {
            if (!$item instanceof \DOMElement) {
                continue;
            }
            $link = ($xpath->query('./a[@href]', $item) ?: null)?->item(0);
            if (!$link instanceof \DOMElement) {
                continue;
            }
            $sections = [];
            foreach ($xpath->query('./span[@data-section]', $item) ?: [] as $section) {
                $sections[] = $section instanceof \DOMElement ? (int)$section->getAttribute('data-section') : 0;
            }
            $items[] = [
                'uid' => (int)$link->getAttribute('data-uid'),
                'url' => $link->getAttribute('href'),
                'sections' => $sections,
                'children' => self::frontendItems($xpath, $item),
            ];
        }

        return $items;
    }
}
