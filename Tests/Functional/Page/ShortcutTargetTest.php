<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Shortcut pages of Fixtures/pages_shortcuts.csv below page 1500 of the site
 * "main", one per shortcut mode and per target the site doesn't deliver.
 */
final class ShortcutTargetTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_shortcuts', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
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
        self::assertSame(['uid' => $uid, 'url' => $url], $this->page('http://localhost/_api/headless_pages/' . $shortcut)['shortcut']);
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
            'page of another site' => [1509],
            'shortcuts leading to each other' => [1518],
            'no subpage' => [1525],
            'folder' => [1526],
        ];
    }

    #[Test]
    #[DataProvider('targetsTheSiteDoesNotDeliver')]
    public function aTargetTheSiteDoesNotDeliverIsNull(int $shortcut): void
    {
        $page = $this->page('http://localhost/_api/headless_pages/' . $shortcut);

        self::assertArrayHasKey('shortcut', $page);
        self::assertNull($page['shortcut']);
    }

    #[Test]
    public function aTargetOfAFrontendUserGroupIsOnlyDeliveredToItsMembers(): void
    {
        self::assertNull($this->page('http://localhost/_api/headless_pages/1507', 2)['shortcut']);
        self::assertSame(
            ['uid' => 1512, 'url' => 'http://localhost/shortcuts/members'],
            $this->page('http://localhost/_api/headless_pages/1507', 1)['shortcut'],
        );
    }

    #[Test]
    public function theTargetFollowsTheRequestLanguage(): void
    {
        self::assertSame(
            ['uid' => 1510, 'url' => 'http://localhost/de/verknuepfungen/ziel'],
            $this->page('http://localhost/de/_api/headless_pages/1501')['shortcut'],
        );
        // Strict: the untranslated target isn't served in German.
        self::assertSame(
            ['uid' => 1515, 'url' => 'http://localhost/shortcuts/english-only'],
            $this->page('http://localhost/_api/headless_pages/1517')['shortcut'],
        );
        self::assertNull($this->page('http://localhost/de/_api/headless_pages/1517')['shortcut']);
    }

    #[Test]
    public function otherPagesHaveNoShortcut(): void
    {
        self::assertArrayNotHasKey('shortcut', $this->page('http://localhost/_api/headless_pages/1510'));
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
    public function theShortcutIsTypedAsOptional(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame(
            ['oneOf' => [['$ref' => '#/components/schemas/HeadlessPagesShortcut'], ['type' => 'null']]],
            array_diff_key($schemas['HeadlessPagesRead']['properties']['shortcut'], ['description' => true]),
        );
        self::assertNotContains('shortcut', $schemas['HeadlessPagesRead']['required']);
        self::assertSame(['uid', 'url'], $schemas['HeadlessPagesShortcut']['required']);
        self::assertFalse($schemas['HeadlessPagesShortcut']['additionalProperties']);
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
