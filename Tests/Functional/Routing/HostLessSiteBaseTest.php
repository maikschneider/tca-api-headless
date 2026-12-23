<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Routing;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * Every URL of a response is absolute. A URL TYPO3 leaves without host (a
 * site base without host) or scheme (a root-relative link or redirect target)
 * gets the ones of the request; a URL below the site base moves to the
 * frontend base. The site "main" with its base replaced, fixtures as in the
 * tests of each response part.
 */
final class HostLessSiteBaseTest extends AbstractApiTestCase
{
    private const FRONTEND_BASE = 'https://www.example.org/app/';

    protected array $coreExtensionsToLoad = ['seo', 'redirects', 'form', 'felogin'];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/content_show',
    ];

    // Copied in setUp() instead, to change the base of "main".
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $fixtures = [
            'pages_composition', 'pages_meta', 'pages_breadcrumbs', 'pages_navigation', 'pages_languages', 'pages_shortcuts',
            'tt_content', 'sys_file_storage', 'sys_file', 'sys_file_metadata', 'sys_file_reference', 'sys_redirect',
        ];
        foreach ($fixtures as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function urlsOfABaseWithoutHostAreOnTheHostOfTheRequest(): void
    {
        $this->configureMain('/');

        self::assertSame($this->expectedUrls('https://cms.example/', 'https://cms.example/', 'https://cms.example'), $this->urls('https://cms.example'));
    }

    #[Test]
    public function urlsOfABaseWithoutHostMoveToTheFrontendBase(): void
    {
        $this->configureMain('/', ['frontendBase' => self::FRONTEND_BASE]);

        self::assertSame($this->expectedUrls(self::FRONTEND_BASE, self::FRONTEND_BASE, 'https://cms.example', 'https://www.example.org'), $this->urls('https://cms.example'));
    }

    #[Test]
    public function pageUrlsOfABaseWithoutSchemeUseHttpsLikeTheFrontend(): void
    {
        $this->configureMain('//cms.example/');

        // Root-relative targets resolve against the request, as in a browser.
        self::assertSame($this->expectedUrls('https://cms.example/', 'http://cms.example/', 'http://cms.example'), $this->urls('http://cms.example'));
    }

    #[Test]
    public function urlsOfABaseWithoutSchemeMoveToTheFrontendBase(): void
    {
        $this->configureMain('//cms.example/', ['frontendBase' => self::FRONTEND_BASE]);

        self::assertSame($this->expectedUrls(self::FRONTEND_BASE, self::FRONTEND_BASE, 'http://cms.example', 'https://www.example.org'), $this->urls('http://cms.example'));
    }

    #[Test]
    public function responsesOfASiteBaseWithoutHostAreNotCachedForOtherHosts(): void
    {
        $this->configureMain('/', ['cache' => ['enabled' => true]]);

        foreach (['https://cms.example', 'https://www.cms.example'] as $origin) {
            $response = $this->request($origin . '/_api/headless_pages?path=/old-about');
            self::assertSame('MISS', $response->getHeaderLine('X-TCA-API-Cache'));
            self::assertSame($origin . '/about', $this->json($response)['redirect']['url']);
        }
    }

    #[Test]
    public function aLanguageWithHostIsNotCachedEitherWhenTheSiteBaseHasNone(): void
    {
        $this->configureMain('/', ['cache' => ['enabled' => true]]);
        // English on a host of its own; German keeps a base without host.
        $configFile = $this->instancePath . '/typo3conf/sites/main/config.yaml';
        file_put_contents($configFile, str_replace("    base: /\n", "    base: 'https://en.example/'\n", (string)file_get_contents($configFile)));
        $this->get(CacheManager::class)->getCache('core')->flush();

        foreach (['https://cms.example', 'https://www.cms.example'] as $origin) {
            // The German base matches any host; the header asks for English.
            $response = $this->executeFrontendSubRequest((new InternalRequest($origin . '/de/_api/headless_pages/40'))->withAddedHeader('X-Locale', '0'));
            self::assertSame('MISS', $response->getHeaderLine('X-TCA-API-Cache'));
            self::assertSame(
                ['https://en.example/meta-defaults', $origin . '/de/meta-standard'],
                \array_slice(array_column($this->json($response)['languages'], 'url'), 0, 2),
            );
        }
    }

    #[Test]
    public function responsesOfABaseWithHostAreCached(): void
    {
        $this->configureMain('http://localhost/', ['cache' => ['enabled' => true]]);

        self::assertSame('MISS', $this->request('http://localhost/_api/headless_navigation/70')->getHeaderLine('X-TCA-API-Cache'));
        self::assertSame('HIT', $this->request('http://localhost/_api/headless_navigation/70')->getHeaderLine('X-TCA-API-Cache'));
    }

    /**
     * @param array<string, mixed> $settings settings of the add-on
     */
    private function configureMain(string $base, array $settings = []): void
    {
        $directory = $this->instancePath . '/typo3conf/sites/main';
        file_put_contents($directory . '/config.yaml', str_replace("base: 'http://localhost/'", "base: '" . $base . "'", (string)file_get_contents($directory . '/config.yaml')));
        $siteSettings = Yaml::parseFile($directory . '/settings.yaml');
        $siteSettings['tca_api_headless'] = array_replace_recursive($siteSettings['tca_api_headless'], $settings);
        file_put_contents($directory . '/settings.yaml', Yaml::dump($siteSettings, 4));
        // The site configuration of a previous test with the same base is cached.
        $this->get(CacheManager::class)->getCache('core')->flush();
    }

    /**
     * @param string $pageBase base of page URLs
     * @param string $relativeBase base of root-relative link and redirect targets to pages, and of the website
     * @param string $fileOrigin origin of file URLs
     * @param string|null $linkOrigin origin of root-relative links to other paths, the file origin by default
     * @return array<string, mixed>
     */
    private function expectedUrls(string $pageBase, string $relativeBase, string $fileOrigin, ?string $linkOrigin = null): array
    {
        return [
            'languages' => [$pageBase . 'meta-defaults', $pageBase . 'de/meta-standard', null, $pageBase . 'es/meta-defaults', $pageBase . 'it/meta-defaults'],
            'canonical' => $pageBase . 'de/meta-standard',
            'schema' => $pageBase . 'de/meta-standard',
            'website' => $relativeBase . 'de/',
            'alternates' => [$pageBase . 'meta-defaults', $pageBase . 'de/meta-standard', $pageBase . 'meta-defaults'],
            'canonical link' => $pageBase . 'about',
            'breadcrumbs' => [$pageBase . 'de/', $pageBase . 'de/pfad', $pageBase . 'de/pfad/nicht-im-menue', $pageBase . 'de/pfad/ziel'],
            'navigation' => [$pageBase . 'de/navigation', $pageBase . 'de/navigation/produkte', $pageBase . 'de/navigation/produkte/a'],
            'shortcut' => $pageBase . 'shortcuts/target',
            'rich text links' => [$pageBase . 'about', ($linkOrigin ?? $fileOrigin) . '/contact', $fileOrigin . '/fileadmin/brochure.pdf', 'mailto:info@example.org'],
            'header link' => $pageBase . 'about',
            'redirects' => [$relativeBase . 'about', $pageBase . 'about', 'https://example.org/moved'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function urls(string $origin): array
    {
        $page = $this->json($this->request($origin . '/de/_api/headless_pages/40'));
        $navigation = $this->json($this->request($origin . '/de/_api/headless_navigation/70'));
        $redirects = [];
        foreach (['/old-about', '/old-home', '/shortcuts/moved'] as $path) {
            $redirects[] = $this->json($this->request($origin . '/_api/headless_pages?path=' . $path))['redirect']['url'];
        }

        return [
            'languages' => array_column($page['languages'], 'url'),
            'canonical' => $page['meta']['canonical'],
            'schema' => $page['meta']['schema']['url'],
            'website' => $page['meta']['schema']['isPartOf']['url'],
            'alternates' => array_column($page['meta']['alternates'], 'href'),
            'canonical link' => $this->json($this->request($origin . '/_api/headless_pages/43'))['meta']['canonical'],
            'breadcrumbs' => array_column($this->json($this->request($origin . '/de/_api/headless_pages/708'))['breadcrumbs'], 'url'),
            'navigation' => [$navigation['url'], $navigation['children'][0]['url'], $navigation['children'][0]['children'][0]['url']],
            'shortcut' => $this->json($this->request($origin . '/_api/headless_pages/1501'))['target']['url'],
            'rich text links' => array_column($this->json($this->request($origin . '/_api/headless_content/1'))['bodytext'][1]['markDefs'], 'href'),
            'header link' => $this->json($this->request($origin . '/_api/headless_content/7'))['header_link']['href'],
            'redirects' => $redirects,
        ];
    }
}
