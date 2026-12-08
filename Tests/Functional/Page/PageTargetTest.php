<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\CreatesLinkPages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * Shortcut pages of Fixtures/pages_shortcuts.csv below page 1500 of the site
 * "main", one per shortcut mode and per target the site doesn't deliver, and
 * the link pages of CreatesLinkPages.
 */
final class PageTargetTest extends AbstractApiTestCase
{
    use CreatesLinkPages;

    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Copies, so a test can change the language fallbacks of a site; the test framework removes them after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        foreach (['pages_shortcuts', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        $this->createLinkPages();
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function shortcutModes(): array
    {
        return [
            'selected page' => [1501, 1510, 'http://localhost/shortcuts/target'],
            'first visible subpage' => [1502, 1522, 'http://localhost/shortcuts/to-first-subpage/first-visible'],
            'parent page' => [1503, 1500, 'http://localhost/shortcuts'],
            // 13.4 picks a random subpage per request, 14.3 dropped the mode and takes the first one.
            'random subpage' => [1504, 1524, 'http://localhost/shortcuts/to-random-subpage/only-subpage'],
            'shortcut to a shortcut' => [1505, 1510, 'http://localhost/shortcuts/target'],
        ];
    }

    #[Test]
    #[DataProvider('shortcutModes')]
    public function aShortcutPageLeadsToItsResolvedTarget(int $shortcut, int $uid, string $url): void
    {
        self::assertSame(['uid' => $uid, 'url' => $url], $this->page('http://localhost/_api/headless_pages/' . $shortcut)['target']);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function urlTargets(): array
    {
        return [
            'external link' => [1530, 'https://typo3.org/'],
            'email link' => [1531, 'mailto:info@example.org'],
            'shortcut to an external link' => [1536, 'https://typo3.org/'],
            'shortcut to a page of another site' => [1509, 'http://other.localhost/other-page'],
        ];
    }

    #[Test]
    #[DataProvider('urlTargets')]
    public function aTargetOutsideTheSiteIsAUrlWithoutUid(int $page, string $url): void
    {
        self::assertSame(['uid' => null, 'url' => $url], $this->page('http://localhost/_api/headless_pages/' . $page)['target']);
    }

    #[Test]
    public function aLinkToAPageLeadsToThatPageOnTypo3Fourteen(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('Link pages of TYPO3 13 link to a URL.');
        }

        self::assertSame(['uid' => 1510, 'url' => 'http://localhost/shortcuts/target'], $this->page('http://localhost/_api/headless_pages/1533')['target']);
        self::assertSame(['uid' => 1510, 'url' => 'http://localhost/shortcuts/target'], $this->page('http://localhost/_api/headless_pages/1534')['target']);
        self::assertSame(
            ['uid' => 1510, 'url' => 'http://localhost/de/verknuepfungen/ziel'],
            $this->page('http://localhost/de/_api/headless_pages/1533')['target'],
        );
        self::assertNull($this->page('http://localhost/_api/headless_pages/1535')['target']);
        self::assertNull($this->page('http://localhost/_api/headless_pages/1537')['target']);
        // A section of the page, and a link with target and title.
        self::assertSame(['uid' => 1510, 'url' => 'http://localhost/shortcuts/target#c12'], $this->page('http://localhost/_api/headless_pages/1539')['target']);
        // The frontend drops the parameters of a link to a page, too.
        self::assertSame(['uid' => 1510, 'url' => 'http://localhost/shortcuts/target'], $this->page('http://localhost/_api/headless_pages/1540')['target']);
        self::assertSame(['uid' => null, 'url' => 'https://typo3.org/'], $this->page('http://localhost/_api/headless_pages/1541')['target']);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function targetsTheSiteDoesNotDeliver(): array
    {
        return [
            'hidden page' => [1506],
            'page of a frontend user group' => [1507],
            'page below a hidden page that extends to subpages' => [1508],
            'shortcuts leading to each other' => [1518],
            'no subpage' => [1525],
            'folder' => [1526],
            'link page without link' => [1532],
        ];
    }

    #[Test]
    #[DataProvider('targetsTheSiteDoesNotDeliver')]
    public function aTargetTheSiteDoesNotDeliverIsNull(int $page): void
    {
        $data = $this->page('http://localhost/_api/headless_pages/' . $page);

        self::assertArrayHasKey('target', $data);
        self::assertNull($data['target']);
    }

    #[Test]
    public function aTargetOfAFrontendUserGroupIsOnlyDeliveredToItsMembers(): void
    {
        self::assertNull($this->page('http://localhost/_api/headless_pages/1507', 2)['target']);
        self::assertSame(
            ['uid' => 1512, 'url' => 'http://localhost/shortcuts/members'],
            $this->page('http://localhost/_api/headless_pages/1507', 1)['target'],
        );
    }

    #[Test]
    public function theTargetFollowsTheRequestLanguage(): void
    {
        self::assertSame(
            ['uid' => 1510, 'url' => 'http://localhost/de/verknuepfungen/ziel'],
            $this->page('http://localhost/de/_api/headless_pages/1501')['target'],
        );
        // Strict: the untranslated target isn't served in German.
        self::assertSame(
            ['uid' => 1515, 'url' => 'http://localhost/shortcuts/english-only'],
            $this->page('http://localhost/_api/headless_pages/1517')['target'],
        );
        self::assertNull($this->page('http://localhost/de/_api/headless_pages/1517')['target']);
        self::assertSame(['uid' => null, 'url' => 'https://typo3.org/de/'], $this->page('http://localhost/de/_api/headless_pages/1530')['target']);
    }

    #[Test]
    public function aPageOfAnotherSiteIsLinkedWhateverItsPageTypeUnlessItHasNoUrl(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');

        $connection->update('pages', ['doktype' => 116], ['uid' => 11]);
        self::assertSame(['uid' => null, 'url' => 'http://other.localhost/other-page'], $this->page('http://localhost/_api/headless_pages/1509')['target']);

        $connection->update('pages', ['doktype' => 254], ['uid' => 11]);
        self::assertNull($this->page('http://localhost/_api/headless_pages/1509')['target']);
    }

    #[Test]
    public function aPageOfAnotherSiteInAnotherLanguageIsLinkedOnlyIfItsAncestorsAreAccessibleInThatLanguage(): void
    {
        // Spanish falls back to German, which the site "language-hosts" has.
        $configFile = $this->instancePath . '/typo3conf/sites/main/config.yaml';
        file_put_contents($configFile, str_replace("fallbackType: free\n    fallbacks: '0'", "fallbackType: free\n    fallbacks: '1'", (string)file_get_contents($configFile)));
        $this->get(CacheManager::class)->getCache('core')->flush();

        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $rows = [
            [1650, 0, 'Language hosts', '/', 0, 0, ['is_siteroot' => 1]],
            [1651, 0, 'Sprachhosts', '/', 1, 1650, []],
            [1680, 1650, 'Section', '/section', 0, 0, ['extendToSubpages' => 1]],
            [1681, 0, 'Bereich', '/bereich', 1, 1680, ['extendToSubpages' => 1]],
            [1684, 0, 'Sección', '/seccion', 3, 1680, ['hidden' => 1, 'extendToSubpages' => 1]],
            [1682, 1680, 'Target', '/section/target', 0, 0, []],
            [1683, 0, 'Ziel', '/bereich/ziel', 1, 1682, []],
            [1670, 1500, 'To another language', '/shortcuts/to-another-language', 0, 0, ['doktype' => 4, 'shortcut' => 1682]],
            [1671, 1500, 'A otro idioma', '/atajos/a-otro-idioma', 3, 1670, ['doktype' => 4, 'shortcut' => 1682]],
        ];
        foreach ($rows as [$uid, $pid, $title, $slug, $languageId, $parent, $fields]) {
            $connection->insert('pages', ['uid' => $uid, 'pid' => $pid, 'title' => $title, 'slug' => $slug, 'sys_language_uid' => $languageId, 'l10n_parent' => $parent] + $fields);
        }

        self::assertSame(['uid' => null, 'url' => 'http://hosts.example.de/bereich/ziel'], $this->page('http://localhost/es/_api/headless_pages/1670')['target']);

        $connection->update('pages', ['hidden' => 1], ['uid' => 1681]);
        self::assertNull($this->page('http://localhost/es/_api/headless_pages/1670')['target']);
    }

    #[Test]
    public function anotherSiteUsesItsOwnFallbacksEvenWithTheSameLanguageId(): void
    {
        $directory = $this->instancePath . '/typo3conf/sites/';
        $configFile = $directory . 'main/config.yaml';
        file_put_contents($configFile, str_replace("navigationTitle: Deutsch\n    fallbackType: strict\n    fallbacks: ''", "navigationTitle: Deutsch\n    fallbackType: fallback\n    fallbacks: '2,0'", (string)file_get_contents($configFile)));
        $configFile = $directory . 'language-hosts/config.yaml';
        file_put_contents($configFile, str_replace("fallbackType: strict\n    fallbacks: ''", "fallbackType: fallback\n    fallbacks: '0'", (string)file_get_contents($configFile)));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        foreach ([
            [1650, 0, 'Language hosts', '/', 0, 0, []],
            [1682, 1650, 'Target', '/target', 0, 0, []],
            [1683, 1650, 'Cible', '/cible', 2, 1682, []],
            [1670, 1500, 'To other fallbacks', '/shortcuts/to-other-fallbacks', 0, 0, ['doktype' => 4, 'shortcut' => 1682]],
        ] as [$uid, $pid, $title, $slug, $languageId, $parent, $fields]) {
            $connection->insert('pages', ['uid' => $uid, 'pid' => $pid, 'title' => $title, 'slug' => $slug, 'sys_language_uid' => $languageId, 'l10n_parent' => $parent] + $fields);
        }
        self::assertSame(['uid' => null, 'url' => 'http://hosts.example.de/target'], $this->page('http://localhost/de/_api/headless_pages/1670')['target']);
    }

    #[Test]
    public function otherPagesHaveNoTarget(): void
    {
        self::assertArrayNotHasKey('target', $this->page('http://localhost/_api/headless_pages/1510'));
    }

    #[Test]
    public function thePathOfAShortcutPageFindsTheShortcutPage(): void
    {
        $collection = $this->json($this->request('http://localhost/_api/headless_pages?path=/shortcuts/to-page'));

        self::assertSame([1501], array_column($collection['hydra:member'], 'uid'));
        self::assertArrayNotHasKey('redirect', $collection);
    }

    #[Test]
    public function withoutExtRedirectsALookupHasNoRedirect(): void
    {
        $collection = $this->json($this->request('http://localhost/_api/headless_pages?path=/shortcuts/moved'));
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame([1516], array_column($collection['hydra:member'], 'uid'));
        self::assertArrayNotHasKey('redirect', $collection);
        self::assertArrayNotHasKey('redirect', $schemas['HeadlessPagesCollection']['properties']);
        self::assertArrayNotHasKey('HeadlessPagesRedirect', $schemas);
    }

    #[Test]
    public function theTargetIsTypedAsOptional(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame(
            ['oneOf' => [['$ref' => '#/components/schemas/HeadlessPagesTarget'], ['type' => 'null']]],
            array_diff_key($schemas['HeadlessPagesRead']['properties']['target'], ['description' => true]),
        );
        self::assertNotContains('target', $schemas['HeadlessPagesRead']['required']);
        self::assertSame(['uid', 'url'], $schemas['HeadlessPagesTarget']['required']);
        self::assertSame(['integer', 'null'], $schemas['HeadlessPagesTarget']['properties']['uid']['type']);
        self::assertFalse($schemas['HeadlessPagesTarget']['additionalProperties']);
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $url, ?int $frontendUser = null): array
    {
        $context = new InternalRequestContext();
        if ($frontendUser !== null) {
            $context = $context->withFrontendUserId($frontendUser);
        }
        $response = $this->executeFrontendSubRequest(new InternalRequest($url), $context);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());

        return $this->json($response);
    }
}
