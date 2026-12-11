<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Navigation;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * The page tree below page 70 of Fixtures/pages_navigation.csv on the site
 * "main" (default depth 2), and below page 30 on the site "second" (depth 1).
 * Page 80 is the root of the site "nested".
 */
final class NavigationTreeTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_composition', 'pages_navigation', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function theTreeReachesTheConfiguredDepthInPageTreeOrder(): void
    {
        self::assertSame([
            'Products' => ['Product A' => []],
            'Shortcut' => [],
            'External' => [],
            'English only' => [],
            'Not in German menu' => [],
        ], $this->titles($this->navigation('http://localhost/_api/headless_navigation/70')));
    }

    #[Test]
    public function aSiteSettingLimitsTheDepth(): void
    {
        $navigation = $this->navigation('http://second.localhost/_api/headless_navigation/30');

        self::assertSame(['Second child' => []], $this->titles($navigation));
    }

    #[Test]
    public function theDepthParameterSetsTheNumberOfLevels(): void
    {
        $url = 'http://localhost/_api/headless_navigation/70?depth=';

        self::assertSame([], $this->titles($this->navigation($url . '1'))['Products']);
        self::assertSame(['Product A' => ['Product A details' => []]], $this->titles($this->navigation($url . '3'))['Products']);
        self::assertSame(['Product A' => []], $this->titles($this->navigation($url . '2'))['Products']);
    }

    #[Test]
    public function aDepthAboveTheSiteMaximumIsCapped(): void
    {
        $navigation = $this->navigation('http://localhost/_api/headless_navigation/70?depth=40');

        self::assertSame(['Product A' => ['Product A details' => []]], $this->titles($navigation)['Products']);
        self::assertSame($navigation, $this->navigation('http://localhost/_api/headless_navigation/70?depth=99999999999999999999'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDepths(): iterable
    {
        yield 'zero' => ['depth=0'];
        yield 'negative' => ['depth=-1'];
        yield 'empty' => ['depth='];
        yield 'fraction' => ['depth=1.5'];
        yield 'text' => ['depth=all'];
        yield 'list' => ['depth[]=1'];
        yield 'final newline' => ['depth=2%0A'];
    }

    #[Test]
    #[DataProvider('invalidDepths')]
    public function anInvalidDepthIsABadRequest(string $query): void
    {
        $response = $this->request('http://localhost/_api/headless_navigation/70?' . $query);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('hydra:Error', $this->json($response)['@type']);
    }

    #[Test]
    public function theDepthParameterIsDocumented(): void
    {
        $operation = $this->openApiDocument('main')['paths']['/_api/headless_navigation/{uid}']['get'];
        $depth = array_values(array_filter($operation['parameters'], static fn (array $parameter): bool => $parameter['name'] === 'depth'));

        self::assertCount(1, $depth);
        self::assertSame('query', $depth[0]['in']);
        self::assertSame(['type' => 'integer', 'minimum' => 1], $depth[0]['schema']);
        self::assertSame(['$ref' => '#/components/schemas/HydraError'], $operation['responses']['400']['content']['application/ld+json']['schema']);
    }

    #[Test]
    public function everyEntryHasItsColumnsAndAbsoluteUrl(): void
    {
        $navigation = $this->navigation('http://localhost/_api/headless_navigation/70');
        $products = $navigation['children'][0];

        self::assertSame('http://localhost/navigation', $navigation['url']);
        self::assertSame([
            '@type' => 'HeadlessNavigation',
            '@id' => '/_api/headless_navigation/71',
            'uid' => 71,
            'title' => 'Products',
            'nav_title' => 'Our products',
            'slug' => '/navigation/products',
            'doktype' => 1,
            'url' => 'http://localhost/navigation/products',
            'current' => false,
            'active' => false,
            'hasSubpages' => true,
        ], array_diff_key($products, ['children' => true]));
        self::assertSame('http://localhost/navigation/products/a', $products['children'][0]['url']);
        self::assertSame([], $products['children'][0]['children']);
        self::assertTrue($products['children'][0]['hasSubpages']);
        self::assertSame([4, 3], array_column(\array_slice($navigation['children'], 1, 2), 'doktype'));
    }

    #[Test]
    public function translatedEntriesHaveTheirTitlesAndUrls(): void
    {
        $navigation = $this->navigation('http://localhost/de/_api/headless_navigation/70');

        self::assertSame([
            'Produkte' => ['Produkt A' => []],
            'Abkürzung' => [],
            'Extern' => [],
            'Nur Deutsch' => [],
        ], $this->titles($navigation));
        self::assertSame('http://localhost/de/navigation', $navigation['url']);
        self::assertSame('Unsere Produkte', $navigation['children'][0]['nav_title']);
        self::assertSame('http://localhost/de/navigation/produkte', $navigation['children'][0]['url']);
        self::assertSame('http://localhost/de/navigation/produkte/a', $navigation['children'][0]['children'][0]['url']);
        self::assertSame(71, $navigation['children'][0]['uid']);
    }

    #[Test]
    public function aPageForAFrontendUserGroupIsOnlyListedForItsMembers(): void
    {
        $url = 'http://localhost/_api/headless_navigation/70';

        self::assertArrayNotHasKey('Members', $this->titles($this->navigation($url)));
        self::assertArrayNotHasKey('Members', $this->titles($this->navigation($url, 2)));
        self::assertSame(['Members child' => []], $this->titles($this->navigation($url, 1))['Members']);
    }

    #[Test]
    public function aScheduledPageAppearsOnceItsStartTimeHasPassed(): void
    {
        $url = 'http://localhost/_api/headless_navigation/70';
        self::assertArrayNotHasKey('Scheduled', $this->titles($this->navigation($url)));

        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => time() - 60], ['uid' => 82]);

        self::assertArrayHasKey('Scheduled', $this->titles($this->navigation($url)));
    }

    #[Test]
    public function thePageTreeOfAnotherSiteIsLeftOut(): void
    {
        $body = (string)$this->request('http://localhost/_api/headless_navigation/70')->getBody();

        self::assertStringNotContainsString('"uid":80', $body);
    }

    #[Test]
    public function linkPagesAndShortcutsHaveTheirTarget(): void
    {
        $navigation = $this->navigation('http://localhost/_api/headless_navigation/70');
        [$products, $shortcut, $external] = $navigation['children'];

        self::assertArrayNotHasKey('target', $products);
        self::assertArrayNotHasKey('target', $navigation);
        self::assertSame(['uid' => 71, 'url' => 'http://localhost/navigation/products'], $shortcut['target']);
        self::assertSame('http://localhost/navigation/shortcut', $shortcut['url']);
        // The link page has no link.
        self::assertNull($external['target']);
        self::assertSame(
            ['uid' => 71, 'url' => 'http://localhost/de/navigation/produkte'],
            $this->navigation('http://localhost/de/_api/headless_navigation/70')['children'][1]['target'],
        );
    }

    #[Test]
    public function theRequestedPageHasItsTarget(): void
    {
        $navigation = $this->navigation('http://localhost/_api/headless_navigation/72');

        self::assertSame(['uid' => 71, 'url' => 'http://localhost/navigation/products'], $navigation['target']);
        self::assertSame([], $navigation['children']);
    }

    #[Test]
    public function theNavigationIsTypedRecursively(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];
        $schema = $schemas['HeadlessNavigationRead'];

        self::assertSame(['$ref' => '#/components/schemas/HeadlessNavigationRead'], $schema['properties']['children']['items']);
        self::assertSame(['type' => ['string', 'null'], 'format' => 'uri'], array_diff_key($schema['properties']['url'], ['description' => true]));
        self::assertSame(
            ['oneOf' => [['$ref' => '#/components/schemas/HeadlessNavigationTarget'], ['type' => 'null']]],
            array_diff_key($schema['properties']['target'], ['description' => true]),
        );
        self::assertSame(['uid', 'url'], $schemas['HeadlessNavigationTarget']['required']);
        self::assertContains('children', $schema['required']);
        self::assertContains('url', $schema['required']);
        self::assertNotContains('target', $schema['required']);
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
     * The subpages as a tree of titles.
     *
     * @param array<string, mixed> $entry
     * @return array<string, mixed>
     */
    private function titles(array $entry): array
    {
        $titles = [];
        foreach ($entry['children'] as $child) {
            $titles[$child['title']] = $this->titles($child);
        }

        return $titles;
    }
}
