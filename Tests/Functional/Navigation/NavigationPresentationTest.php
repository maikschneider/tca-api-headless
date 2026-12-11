<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Navigation;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * hasSubpages and spacers of the navigation below page 7000 of
 * Fixtures/pages_navigation_presentation.csv on the site "main".
 */
final class NavigationPresentationTest extends AbstractApiTestCase
{
    private const SPACERS = "    spacers: true\n";

    // Copied for every test instead of linked, so a test can change the settings of a site.
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        // The instance is reused for every test: undo the settings an earlier test wrote.
        $this->writeMainSettings();
        foreach (['pages_navigation_presentation', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function aPageAtTheDepthLimitHasSubpagesButNoChildren(): void
    {
        $navigation = $this->navigation('http://localhost/_api/headless_navigation/7000?depth=1');

        self::assertTrue($navigation['hasSubpages']);
        self::assertSame([
            'With subpages' => true,
            'Only left-out subpages' => false,
            'Only a spacer below' => false,
            'Untranslated subpage' => true,
            'Leaf' => false,
            'To the spacer' => false,
        ], array_column($navigation['children'], 'hasSubpages', 'title'));
        self::assertSame([[], [], [], [], [], []], array_column($navigation['children'], 'children'));

        $child = $this->navigation('http://localhost/_api/headless_navigation/7000?depth=2')['children'][0]['children'][0];
        self::assertSame(['Child', true, []], [$child['title'], $child['hasSubpages'], $child['children']]);
    }

    #[Test]
    public function withADepthOfZeroThePageHasSubpagesButNoChildren(): void
    {
        $this->writeMainSettings("    depth: 0\n");

        $navigation = $this->navigation('http://localhost/_api/headless_navigation/7000');
        self::assertSame([true, []], [$navigation['hasSubpages'], $navigation['children']]);
        self::assertFalse($this->navigation('http://localhost/_api/headless_navigation/7006')['hasSubpages']);
    }

    #[Test]
    public function aboveTheDepthLimitHasSubpagesIsWhetherThereAreChildren(): void
    {
        $navigation = $this->navigation('http://localhost/_api/headless_navigation/7000?depth=3');

        $entries = 0;
        $walk = static function (array $entry, int $level) use (&$walk, &$entries): void {
            $entries++;
            if ($level < 3) {
                self::assertSame($entry['children'] !== [], $entry['hasSubpages'], $entry['title']);
            }
            foreach ($entry['children'] as $child) {
                $walk($child, $level + 1);
            }
        };
        $walk($navigation, 0);

        self::assertSame(['Grandchild', false], [$navigation['children'][0]['children'][0]['children'][0]['title'], $navigation['children'][0]['children'][0]['children'][0]['hasSubpages']]);
        self::assertSame(10, $entries);
    }

    #[Test]
    public function subpagesOfOtherGroupsOnlyCountForTheirMembers(): void
    {
        $url = 'http://localhost/_api/headless_navigation/7000?depth=1';

        self::assertFalse($this->entry($this->navigation($url), 'Only left-out subpages')['hasSubpages']);
        self::assertFalse($this->entry($this->navigation($url, 2), 'Only left-out subpages')['hasSubpages']);
        self::assertTrue($this->entry($this->navigation($url, 1), 'Only left-out subpages')['hasSubpages']);
    }

    #[Test]
    public function aScheduledSubpageCountsOnceItsStartTimeHasPassed(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => time() - 60], ['uid' => 7015]);

        self::assertTrue($this->entry($this->navigation('http://localhost/_api/headless_navigation/7000?depth=1'), 'Only left-out subpages')['hasSubpages']);
    }

    #[Test]
    public function subpagesCountInTheRequestLanguage(): void
    {
        $navigation = $this->navigation('http://localhost/de/_api/headless_navigation/7000?depth=1');

        self::assertSame([
            'Mit Unterseiten' => true,
            'Nur ausgelassene Unterseiten' => false,
            'Nur ein Abstandhalter darunter' => false,
            // Its only subpage has no German translation, and German doesn't fall back.
            'Unübersetzte Unterseite' => false,
            'Blatt' => false,
            'Zum Abstandhalter' => false,
        ], array_column($navigation['children'], 'hasSubpages', 'title'));
        self::assertTrue($this->navigation('http://localhost/de/_api/headless_navigation/7000?depth=2')['children'][0]['children'][0]['hasSubpages']);
    }

    #[Test]
    public function spacersAreLeftOutByDefault(): void
    {
        $body = (string)$this->requestAs('http://localhost/_api/headless_navigation/7000?depth=3', null)->getBody();

        self::assertStringNotContainsString('"doktype":199', $body);
        self::assertStringNotContainsString('Below spacer', $body);
    }

    #[Test]
    public function withTheSettingSpacersAreEntriesWithoutUrl(): void
    {
        $this->writeMainSettings(self::SPACERS);

        $response = $this->requestAs('http://localhost/_api/headless_navigation/7000?depth=1', null);
        $navigation = $this->json($response);
        $spacer = $this->entry($navigation, 'Spacer');

        self::assertSame([
            '@type' => 'HeadlessNavigation',
            '@id' => '/_api/headless_navigation/7003',
            'uid' => 7003,
            'title' => 'Spacer',
            'nav_title' => '',
            'slug' => '/presentation/spacer',
            'doktype' => 199,
            'url' => null,
            'current' => false,
            'active' => false,
            'hasSubpages' => true,
            'children' => [],
        ], $spacer);
        self::assertTrue($this->entry($navigation, 'Only a spacer below')['hasSubpages']);
        self::assertSame(
            ['With subpages', 'Only left-out subpages', 'Spacer', 'Only a spacer below', 'Untranslated subpage', 'Leaf', 'To the spacer'],
            array_column($navigation['children'], 'title'),
        );
        self::assertMatchesSchema($this->openApiDocument('main'), 'HeadlessNavigationRead', $response);
    }

    #[Test]
    public function withTheSettingSubpagesOfSpacersAreListed(): void
    {
        $this->writeMainSettings(self::SPACERS);

        $spacer = $this->entry($this->navigation('http://localhost/de/_api/headless_navigation/7000?depth=2'), 'Abstandhalter');

        self::assertNull($spacer['url']);
        self::assertSame(['Unter dem Abstandhalter'], array_column($spacer['children'], 'title'));
        self::assertSame('http://localhost/de/darstellung/abstandhalter/unten', $spacer['children'][0]['url']);
    }

    #[Test]
    public function aSpacerIsActiveAboveTheCurrentPageButNeverCurrent(): void
    {
        $this->writeMainSettings(self::SPACERS);
        $url = 'http://localhost/_api/headless_navigation/7000?depth=2';

        $spacer = $this->entry($this->navigation($url . '&current=7016'), 'Spacer');
        self::assertSame([false, true], [$spacer['current'], $spacer['active']]);
        self::assertTrue($spacer['children'][0]['current']);

        self::assertSame(
            (string)$this->requestAs($url, null)->getBody(),
            (string)$this->requestAs($url . '&current=7003', null)->getBody(),
        );
    }

    #[Test]
    public function aShortcutToASpacerLeadsNowhere(): void
    {
        foreach ([false, true] as $spacers) {
            $this->writeMainSettings($spacers ? self::SPACERS : '');

            self::assertNull($this->entry($this->navigation('http://localhost/_api/headless_navigation/7000?depth=1'), 'To the spacer')['target']);
        }
    }

    #[Test]
    public function aSpacerIsNoNavigationRoot(): void
    {
        $this->writeMainSettings(self::SPACERS);

        self::assertSame(404, $this->requestAs('http://localhost/_api/headless_navigation/7003', null)->getStatusCode());
        self::assertSame(404, $this->requestAs('http://localhost/de/_api/headless_navigation/7003', null)->getStatusCode());
        self::assertSame(200, $this->requestAs('http://localhost/_api/headless_navigation/7016', null)->getStatusCode());
    }

    #[Test]
    public function theContractTypesHasSubpagesAndSpacers(): void
    {
        $schema = $this->openApiDocument('main')['components']['schemas']['HeadlessNavigationRead'];

        self::assertSame('boolean', $schema['properties']['hasSubpages']['type']);
        self::assertContains('hasSubpages', $schema['required']);
        self::assertSame(['string', 'null'], $schema['properties']['url']['type']);
        self::assertContains(199, $schema['properties']['doktype']['enum']);
    }

    /**
     * Lines added to the navigation settings of the site "main".
     */
    private function writeMainSettings(string $navigation = ''): void
    {
        $settings = (string)file_get_contents(__DIR__ . '/../Fixtures/Sites/main/settings.yaml');
        $settings = str_replace("    maxDepth: 3\n", "    maxDepth: 3\n" . $navigation, $settings);
        file_put_contents($this->instancePath . '/typo3conf/sites/main/settings.yaml', $settings);
        // The site configuration of an earlier request is cached.
        $this->get(CacheManager::class)->getCache('core')->flush();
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
     * @param array<string, mixed> $navigation
     * @return array<string, mixed>
     */
    private function entry(array $navigation, string $title): array
    {
        foreach ($navigation['children'] as $child) {
            if ($child['title'] === $title) {
                return $child;
            }
        }
        self::fail('No entry ' . $title);
    }
}
