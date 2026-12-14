<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Bootstrap;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Dispatcher\RequestContext;
use MaikSchneider\TcaApi\Enum\AccessRole;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessBootstrapHandler;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The bootstrap of the site "main" (http://localhost/), which names the
 * navigation "main" from its root page 1 and lists the setting
 * tca_api_headless.navigation.maxDepth.
 */
final class BootstrapTest extends AbstractApiTestCase
{
    // Copied in setUp() instead, to change the configuration of the site in a test.
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        // The site configuration of an earlier test would outlive its copy.
        $this->get(CacheManager::class)->getCache('core')->flush();
        foreach (['fe_groups', 'fe_users', 'pages_access'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function itHasTheFourSectionsOnly(): void
    {
        $bootstrap = $this->fetch('http://localhost/_api/headless_bootstrap');

        self::assertSame(['site', 'languages', 'navigations', 'settings'], array_keys($bootstrap));
        self::assertSame(['identifier' => 'main', 'rootPageId' => 1, 'websiteTitle' => null, 'frontendBase' => 'http://localhost/'], $bootstrap['site']);
        self::assertSame(['main'], array_keys($bootstrap['navigations']));
        self::assertSame(['tca_api_headless.navigation.maxDepth' => 3], $bootstrap['settings']);
    }

    #[Test]
    public function theLanguagesAreTheEnabledLanguagesOfTheSite(): void
    {
        $languages = $this->fetch('http://localhost/de/_api/headless_bootstrap')['languages'];

        self::assertSame([0, 1, 2, 3, 4], array_column($languages, 'languageId'));
        self::assertSame(
            ['languageId' => 3, 'locale' => 'es-ES', 'hreflang' => 'es-ES', 'title' => 'Spanish', 'navigationTitle' => 'Español', 'base' => 'http://localhost/es/', 'fallbacks' => [0]],
            $languages[3],
        );
        self::assertSame(['http://localhost/', 'http://localhost/de/'], array_column(\array_slice($languages, 0, 2), 'base'));

        $this->changeConfiguration(static function (array $configuration): array {
            $configuration['languages'][4]['enabled'] = false;
            return $configuration;
        });
        self::assertSame([0, 1, 2, 3], array_column($this->fetch('http://localhost/_api/headless_bootstrap')['languages'], 'languageId'));
    }

    #[Test]
    #[DataProvider('navigationLanguages')]
    public function aNavigationIsTheNavigationOfItsPage(string $language, string $pageUid): void
    {
        $this->changeSettings(['tca_api_headless' => ['bootstrap' => ['navigations' => ['main:1', 'section:' . $pageUid]]]]);
        $bootstrap = $this->fetch('http://localhost/' . $language . '_api/headless_bootstrap');

        self::assertSame($this->fetch('http://localhost/' . $language . '_api/headless_navigation/1'), $bootstrap['navigations']['main']);
        self::assertSame($this->fetch('http://localhost/' . $language . '_api/headless_navigation/' . $pageUid), $bootstrap['navigations']['section']);
        self::assertNotSame([], $bootstrap['navigations']['main']['children']);
    }

    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function navigationLanguages(): \Generator
    {
        yield 'English' => ['', '400'];
        yield 'German' => ['de/', '400'];
    }

    #[Test]
    public function aNavigationOfAPageThatIsNotDeliveredIsNull(): void
    {
        $this->changeSettings(['tca_api_headless' => ['bootstrap' => ['navigations' => ['main:1', 'storage:3', 'missing:99999', 'other:10']]]]);

        self::assertSame(
            ['main' => null, 'storage' => null, 'missing' => null, 'other' => null],
            $this->fetch('http://localhost/fr/_api/headless_bootstrap')['navigations'],
        );
        $english = $this->fetch('http://localhost/_api/headless_bootstrap')['navigations'];
        self::assertSame(1, $english['main']['uid']);
        self::assertSame(['storage' => null, 'missing' => null, 'other' => null], array_slice($english, 1));
    }

    #[Test]
    public function aNavigationTheSiteDoesNotServeIsNull(): void
    {
        $this->changeSettings(['tca_api' => ['allowedResources' => 'headless_pages,headless_bootstrap']]);

        self::assertSame(['main' => null], $this->fetch('http://localhost/_api/headless_bootstrap')['navigations']);
        $document = $this->openApiDocument('main');
        self::assertSame(['type' => 'null'], array_diff_key($document['components']['schemas']['HeadlessBootstrapRead']['properties']['navigations']['properties']['main'], ['description' => true]));
        self::assertMatchesSchema($document, 'HeadlessBootstrapRead', $this->request('http://localhost/_api/headless_bootstrap'));
    }

    #[Test]
    public function onlyANavigationAnyoneMayReadIsServed(): void
    {
        $raw = require __DIR__ . '/../../../Configuration/TcaApi/HeadlessNavigation.php';
        $context = new RequestContext($this->get(SiteFinder::class)->getSiteByIdentifier('main')->getSettings(), new ServerRequest('http://localhost/_api/headless_bootstrap'));

        self::assertTrue(HeadlessBootstrapHandler::servesNavigation(ApiDefinition::fromArray($raw), $context));
        $disabled = $raw;
        $disabled['general']['enabledSetting'] = 'tca_api_headless.cache.enabled';
        self::assertFalse(HeadlessBootstrapHandler::servesNavigation(ApiDefinition::fromArray($disabled), $context));
        $raw['security'] = ['show' => AccessRole::FE_USER];
        self::assertFalse(HeadlessBootstrapHandler::servesNavigation(ApiDefinition::fromArray($raw), $context));
    }

    #[Test]
    public function theParametersOfANavigationRequestDoNotApply(): void
    {
        self::assertSame(
            $this->fetch('http://localhost/_api/headless_bootstrap'),
            $this->fetch('http://localhost/_api/headless_bootstrap?depth=1&current=2&fields[]=title'),
        );
    }

    #[Test]
    public function theNavigationsAndSettingsAreEmptyUnlessListed(): void
    {
        $file = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        $settings = Yaml::parseFile($file);
        unset($settings['tca_api_headless']['bootstrap']);
        file_put_contents($file, Yaml::dump($settings, 99, 2));
        $this->get(CacheManager::class)->getCache('core')->flush();

        $response = $this->request('http://localhost/_api/headless_bootstrap');

        self::assertSame(200, $response->getStatusCode());
        self::assertStringEndsWith('"navigations":{},"settings":{}}', (string)$response->getBody());
    }

    #[Test]
    public function aListedSettingThatIsNotSetIsNull(): void
    {
        $this->changeSettings(['tca_api_headless' => ['bootstrap' => ['settings' => ['tca_api_headless.frontendBase', 'tca_api_headless.contentTypes', 'unknown.setting', ' ']]]]);

        $settings = $this->fetch('http://localhost/_api/headless_bootstrap')['settings'];

        self::assertSame(['tca_api_headless.frontendBase', 'tca_api_headless.contentTypes', 'unknown.setting'], array_keys($settings));
        self::assertSame('', $settings['tca_api_headless.frontendBase']);
        self::assertContains('textmedia', $settings['tca_api_headless.contentTypes']);
        self::assertNull($settings['unknown.setting']);
    }

    #[Test]
    public function aMemberGetsTheNavigationOfItsGroupsAndNoUserData(): void
    {
        $member = (new InternalRequestContext())->withFrontendUserId(1);
        $bootstrap = $this->json($this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_bootstrap'), $member));
        $anonymous = $this->fetch('http://localhost/_api/headless_bootstrap');

        self::assertSame($this->json($this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_navigation/1'), $member)), $bootstrap['navigations']['main']);
        self::assertNotSame($anonymous['navigations'], $bootstrap['navigations']);
        unset($bootstrap['navigations'], $anonymous['navigations']);
        self::assertSame($anonymous, $bootstrap);
    }

    #[Test]
    public function theWebsiteTitleOfTheLanguageComesFirst(): void
    {
        $this->changeConfiguration(static function (array $configuration): array {
            $configuration['websiteTitle'] = ' Example ';
            $configuration['languages'][1]['websiteTitle'] = 'Beispiel';
            return $configuration;
        });

        self::assertSame('Example', $this->fetch('http://localhost/_api/headless_bootstrap')['site']['websiteTitle']);
        self::assertSame('Beispiel', $this->fetch('http://localhost/de/_api/headless_bootstrap')['site']['websiteTitle']);
    }

    #[Test]
    public function theUrlsAreOnTheFrontendBase(): void
    {
        $this->changeSettings(['tca_api_headless' => ['frontendBase' => 'https://www.example.org/app/']]);

        $bootstrap = $this->fetch('http://localhost/de/_api/headless_bootstrap');

        self::assertSame('https://www.example.org/app/', $bootstrap['site']['frontendBase']);
        self::assertSame(['https://www.example.org/app/', 'https://www.example.org/app/de/'], array_column(\array_slice($bootstrap['languages'], 0, 2), 'base'));
        self::assertSame('https://www.example.org/app/de/', $bootstrap['navigations']['main']['url']);
    }

    #[Test]
    public function aSiteBaseWithoutHostTakesTheHostOfTheRequest(): void
    {
        $bootstrap = $this->fetch('http://scheme-less.localhost/_api/headless_bootstrap');

        self::assertSame('http://scheme-less.localhost/', $bootstrap['site']['frontendBase']);
        self::assertSame('http://scheme-less.localhost/', $bootstrap['languages'][0]['base']);
    }

    #[Test]
    public function aMisconfiguredNavigationIsRejected(): void
    {
        $this->changeSettings(['tca_api_headless' => ['bootstrap' => ['navigations' => ['main:1', 'main:5']]]]);

        $this->expectExceptionCode(1797300001);
        HeadlessBootstrapHandler::navigationPages($this->get(SiteFinder::class)->getSiteByIdentifier('main')->getSettings());
    }

    #[Test]
    public function theBootstrapIsOffWhereTheSiteTurnsTheAddOnOff(): void
    {
        self::assertSame(404, $this->request('http://other.localhost/_api/headless_bootstrap')->getStatusCode());
    }

    #[Test]
    public function theResponsesMatchTheOpenApiDocument(): void
    {
        $this->changeSettings(['tca_api_headless' => ['bootstrap' => [
            'navigations' => ['main:1', 'missing:99999', '123:1'],
            'settings' => ['tca_api_headless.navigation.maxDepth', 'tca_api_headless.enabled', 'tca_api_headless.frontendBase', 'tca_api_headless.contentTypes', 'unknown.setting'],
        ]]]);
        $document = $this->openApiDocument('main');
        $read = $document['components']['schemas']['HeadlessBootstrapRead']['properties'];

        // A numeric name is a property name too, a string.
        self::assertSame(['main', 'missing', '123'], $document['components']['schemas']['HeadlessBootstrapRead']['properties']['navigations']['required']);
        self::assertSame(
            ['integer', 'boolean', 'string', 'array', 'null'],
            array_column(array_values($read['settings']['properties']), 'type'),
        );
        self::assertMatchesSchema($document, 'HeadlessBootstrapRead', $this->request('http://localhost/_api/headless_bootstrap'));
        self::assertMatchesSchema($document, 'HeadlessBootstrapRead', $this->request('http://localhost/fr/_api/headless_bootstrap'));
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(string $url): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());

        return $this->json($response);
    }

    /**
     * @param array<string, mixed> $settings merged into the settings of the site "main"
     */
    private function changeSettings(array $settings): void
    {
        $file = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        $current = Yaml::parseFile($file);
        // Lists replace lists.
        foreach ($settings['tca_api_headless']['bootstrap'] ?? [] as $key => $list) {
            unset($current['tca_api_headless']['bootstrap'][$key]);
        }
        file_put_contents($file, Yaml::dump(array_replace_recursive($current, $settings), 99, 2));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }

    /**
     * @param \Closure(array<string, mixed>): array<string, mixed> $change
     */
    private function changeConfiguration(\Closure $change): void
    {
        $file = $this->instancePath . '/typo3conf/sites/main/config.yaml';
        file_put_contents($file, Yaml::dump($change(Yaml::parseFile($file)), 99, 2));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }
}
