<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Navigation;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * The current and active state of the navigation below page 70 of
 * Fixtures/pages_navigation.csv, compared with the CUR and ACT states of a
 * frontend menu of the same pages (Fixtures/TypoScript/navigation-state.typoscript).
 */
final class NavigationStateTest extends AbstractApiTestCase
{
    private bool $hasLinkPage;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_composition', 'pages_navigation', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        // Only TYPO3 14 has link pages leading to a page.
        $this->hasLinkPage = (new Typo3Version())->getMajorVersion() >= 14;
        if ($this->hasLinkPage) {
            $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', [
                'uid' => 89, 'pid' => 70, 'title' => 'Link to products', 'slug' => '/navigation/link-to-products',
                'doktype' => 3, 'link' => 't3://page?uid=71', 'sorting' => 896,
            ]);
        }
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/navigation-state.typoscript']);
    }

    #[Test]
    public function aLinkPageIsNeitherCurrentNorActiveByThePageItLinksTo(): void
    {
        if (!$this->hasLinkPage) {
            self::markTestSkipped('TYPO3 13 has no link pages leading to a page.');
        }

        $states = $this->states($this->navigation('http://localhost/_api/headless_navigation/70?current=71'));

        self::assertSame('no', $states['Link to products']);
    }

    #[Test]
    public function withoutACurrentPageNoEntryIsCurrentOrActive(): void
    {
        $states = $this->states($this->navigation('http://localhost/_api/headless_navigation/70'));

        self::assertNotEmpty($states);
        self::assertSame(['no'], array_values(array_unique($states)));
    }

    #[Test]
    public function theCurrentPageAndItsAncestorsAreActive(): void
    {
        $navigation = $this->navigation('http://localhost/_api/headless_navigation/70?current=74');

        self::assertTrue($navigation['active']);
        self::assertFalse($navigation['current']);
        self::assertSame(['Navigation' => 'act', 'Our products' => 'act', 'Product A' => 'cur', 'Shortcut' => 'act'], array_diff($this->states($navigation), ['no']));
    }

    #[Test]
    public function aShortcutIsCurrentAndActiveByThePageItLeadsTo(): void
    {
        $states = $this->states($this->navigation('http://localhost/_api/headless_navigation/70?current=71'));

        self::assertSame(['Navigation' => 'act', 'Our products' => 'cur', 'Shortcut' => 'cur'], array_diff($states, ['no']));
    }

    #[Test]
    public function theRequestedPageIsCurrentItself(): void
    {
        $navigation = $this->navigation('http://localhost/_api/headless_navigation/71?current=71');

        self::assertTrue($navigation['current']);
        self::assertTrue($navigation['active']);
        self::assertSame(['no'], array_values(array_unique(array_diff_key($this->states($navigation), ['Our products' => true]))));
    }

    #[Test]
    public function aCurrentPageOutsideTheTreeMakesItsAncestorsActive(): void
    {
        // Product A details is a level deeper than the default depth, and Not in menu is hidden in menus.
        self::assertSame(
            ['Navigation' => 'act', 'Our products' => 'act', 'Product A' => 'act', 'Shortcut' => 'act'],
            array_diff($this->states($this->navigation('http://localhost/_api/headless_navigation/70?current=77')), ['no']),
        );
        self::assertSame(
            ['Navigation' => 'act', 'Our products' => 'act', 'Shortcut' => 'act'],
            array_diff($this->states($this->navigation('http://localhost/_api/headless_navigation/70?current=78')), ['no']),
        );
    }

    #[Test]
    public function aPageForAFrontendUserGroupIsCurrentOnlyForItsMembers(): void
    {
        $url = 'http://localhost/_api/headless_navigation/70?current=79';

        self::assertSame(['Navigation' => 'act', 'Members' => 'cur'], array_diff($this->states($this->navigation($url, 1)), ['no']));
        self::assertSame($this->navigation('http://localhost/_api/headless_navigation/70'), $this->navigation($url));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function pagesNotDelivered(): iterable
    {
        yield 'hidden' => ['', 84];
        yield 'scheduled' => ['', 82];
        yield 'expired' => ['', 83];
        yield 'folder' => ['', 76];
        yield 'root of another site in the tree' => ['', 80];
        yield 'page of another site' => ['', 31];
        yield 'unknown' => ['', 99999];
        yield 'hidden in the default language' => ['', 87];
        yield 'untranslated in a strict language' => ['/de', 85];
    }

    /**
     * A page the visitor can't be on leaves the navigation as it is without
     * one: neither it nor its ancestors are told apart.
     */
    #[Test]
    #[DataProvider('pagesNotDelivered')]
    public function aPageThatIsNotDeliveredIsIgnored(string $language, int $uid): void
    {
        $url = 'http://localhost' . $language . '/_api/headless_navigation/70';

        self::assertSame($this->navigation($url), $this->navigation($url . '?current=' . $uid));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidCurrentPages(): iterable
    {
        yield 'zero' => ['current=0'];
        yield 'negative' => ['current=-1'];
        yield 'empty' => ['current='];
        yield 'text' => ['current=home'];
        yield 'list' => ['current[]=71'];
        yield 'final newline' => ['current=71%0A'];
    }

    #[Test]
    #[DataProvider('invalidCurrentPages')]
    public function anInvalidCurrentPageIsABadRequest(string $query): void
    {
        $response = $this->request('http://localhost/_api/headless_navigation/70?' . $query);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('The query parameter "current" must be a positive integer.', $this->json($response)['hydra:description']);
    }

    /**
     * @return iterable<string, array{string, int, ?int}>
     */
    public static function frontendPages(): iterable
    {
        yield 'first level' => ['', 71, null];
        yield 'second level' => ['', 74, null];
        yield 'below the tree' => ['', 77, null];
        yield 'below a page hidden in menus' => ['', 78, null];
        yield 'other branch' => ['', 85, null];
        yield 'frontend user' => ['', 81, 1];
        yield 'below a page for a group' => ['', 81, null];
        yield 'page for a group' => ['', 79, 1];
        yield 'German' => ['/de', 74, null];
    }

    /**
     * The entries are those of the frontend menu, in the same state. Only
     * the frontend lists the root page of another site; the link page
     * without a link is left out, which only TYPO3 13 lists.
     */
    #[Test]
    #[DataProvider('frontendPages')]
    public function entriesHaveTheStateOfTheFrontendMenu(string $language, int $uid, ?int $frontendUser): void
    {
        $html = (string)$this->requestAs('http://localhost' . $language . '/?id=' . $uid, $frontendUser)->getBody();
        preg_match_all('#<li class="(no|act|cur)">([^<]*)#', $html, $matches, PREG_SET_ORDER);
        $menu = [];
        foreach ($matches as [, $state, $title]) {
            $menu[html_entity_decode($title)] = $state;
        }
        unset($menu['Nested site'], $menu['External'], $menu['Extern']);

        $navigation = $this->navigation('http://localhost' . $language . '/_api/headless_navigation/70?current=' . $uid, $frontendUser);
        $states = $this->states($navigation);
        unset($states[$navigation['title']], $states['External'], $states['Extern']);

        self::assertNotEmpty($menu);
        self::assertSame($menu, $states);
    }

    #[Test]
    public function theStateAndTheCurrentParameterAreDocumented(): void
    {
        $document = $this->openApiDocument('main');
        $schema = $document['components']['schemas']['HeadlessNavigationRead'];
        $operation = $document['paths']['/_api/headless_navigation/{uid}']['get'];
        $current = array_values(array_filter($operation['parameters'], static fn (array $parameter): bool => $parameter['name'] === 'current'));

        self::assertSame('boolean', $schema['properties']['current']['type']);
        self::assertSame('boolean', $schema['properties']['active']['type']);
        self::assertContains('current', $schema['required']);
        self::assertContains('active', $schema['required']);
        self::assertCount(1, $current);
        self::assertSame('query', $current[0]['in']);
        self::assertSame(['type' => 'integer', 'minimum' => 1], $current[0]['schema']);
    }

    /**
     * @return array<string, mixed>
     */
    private function navigation(string $url, ?int $frontendUser = null): array
    {
        $response = $this->requestAs($url, $frontendUser);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response);
    }

    private function requestAs(string $url, ?int $frontendUser): ResponseInterface
    {
        $context = new InternalRequestContext();
        if ($frontendUser !== null) {
            $context = $context->withFrontendUserId($frontendUser);
        }

        return $this->executeFrontendSubRequest(new InternalRequest($url), $context);
    }

    /**
     * The entry and its subpages in tree order, by the title a menu shows:
     * "cur" for current, "act" for active, "no" for neither.
     *
     * @param array<string, mixed> $entry
     * @return array<string, string>
     */
    private function states(array $entry): array
    {
        $states = [($entry['nav_title'] ?: $entry['title']) => $entry['current'] ? 'cur' : ($entry['active'] ? 'act' : 'no')];
        foreach ($entry['children'] as $child) {
            $states += $this->states($child);
        }

        return $states;
    }
}
