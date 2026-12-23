<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Routing;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The site "main" with a frontend base on another host and below a path; the
 * site "navigation-only" without one. Fixtures as in the tests of each
 * response part; page 520 of Fixtures/pages_frontend_base.csv below the root
 * of the site "scheme-less" links to that root.
 */
final class FrontendBaseTest extends AbstractApiTestCase
{
    private const FRONTEND_BASE = 'https://www.example.org/app/';

    protected array $coreExtensionsToLoad = ['seo', 'redirects', 'form', 'felogin'];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/content_show',
    ];

    // Copied in setUp() instead, to give "main" a frontend base.
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $settingsFile = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        $settings = Yaml::parseFile($settingsFile);
        $settings['tca_api_headless']['frontendBase'] = self::FRONTEND_BASE;
        file_put_contents($settingsFile, Yaml::dump($settings, 4));

        $fixtures = [
            'pages_composition', 'pages_meta', 'pages_breadcrumbs', 'pages_navigation', 'pages_languages', 'pages_shortcuts',
            'tt_content', 'sys_file_storage', 'sys_file', 'sys_file_metadata', 'sys_file_reference', 'sys_redirect',
        ];
        foreach ($fixtures as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        if (!is_dir($this->instancePath . '/fileadmin')) {
            mkdir($this->instancePath . '/fileadmin');
        }
        copy(__DIR__ . '/../Fixtures/Files/og-image.png', $this->instancePath . '/fileadmin/og-image.png');
    }

    #[Test]
    public function canonicalSchemaUrlAndAlternatesUseTheFrontendBase(): void
    {
        $alternates = [
            ['hreflang' => 'en-US', 'href' => 'https://www.example.org/app/meta-defaults'],
            ['hreflang' => 'de-DE', 'href' => 'https://www.example.org/app/de/meta-standard'],
            ['hreflang' => 'x-default', 'href' => 'https://www.example.org/app/meta-defaults'],
        ];

        $meta = $this->json($this->request('http://localhost/de/_api/headless_pages/40'))['meta'];
        self::assertSame('https://www.example.org/app/de/meta-standard', $meta['canonical']);
        self::assertSame('https://www.example.org/app/de/meta-standard', $meta['schema']['url']);
        self::assertSame('https://www.example.org/app/de/', $meta['schema']['isPartOf']['url']);
        self::assertSame(
            ['https://www.example.org/app/de/', 'https://www.example.org/app/de/meta-standard'],
            array_column($meta['schema']['breadcrumb']['itemListElement'], 'item'),
        );
        self::assertSame($alternates, $meta['alternates']);

        // A canonical link to a page.
        self::assertSame('https://www.example.org/app/about', $this->json($this->request('http://localhost/_api/headless_pages/43'))['meta']['canonical']);
    }

    #[Test]
    public function imagesStayOnTheTypo3Host(): void
    {
        $images = $this->json($this->request('http://localhost/_api/headless_pages/41'))['og_image'];

        self::assertMatchesRegularExpression('#^http://localhost/fileadmin/\S+\.png$#', $images[0]['publicUrl']);
    }

    #[Test]
    public function languageVersionsUseTheFrontendBase(): void
    {
        $urls = array_column($this->json($this->request('http://localhost/_api/headless_pages/40'))['languages'], 'url', 'languageId');

        self::assertSame('https://www.example.org/app/meta-defaults', $urls[0]);
        self::assertSame('https://www.example.org/app/de/meta-standard', $urls[1]);
        foreach (array_filter($urls) as $url) {
            self::assertStringStartsWith(self::FRONTEND_BASE, $url);
        }
    }

    #[Test]
    public function breadcrumbsUseTheFrontendBase(): void
    {
        self::assertSame([
            'https://www.example.org/app/de/',
            'https://www.example.org/app/de/pfad',
            'https://www.example.org/app/de/pfad/nicht-im-menue',
            'https://www.example.org/app/de/pfad/ziel',
        ], array_column($this->json($this->request('http://localhost/de/_api/headless_pages/708'))['breadcrumbs'], 'url'));
    }

    #[Test]
    public function navigationUsesTheFrontendBase(): void
    {
        $navigation = $this->json($this->request('http://localhost/de/_api/headless_navigation/70'));

        self::assertSame('https://www.example.org/app/de/navigation', $navigation['url']);
        self::assertSame('https://www.example.org/app/de/navigation/produkte', $navigation['children'][0]['url']);
        self::assertSame('https://www.example.org/app/de/navigation/produkte/a', $navigation['children'][0]['children'][0]['url']);
    }

    #[Test]
    public function aShortcutTargetUsesTheFrontendBase(): void
    {
        self::assertSame(
            ['uid' => 1510, 'url' => 'https://www.example.org/app/shortcuts/target'],
            $this->json($this->request('http://localhost/_api/headless_pages/1501'))['target'],
        );
    }

    #[Test]
    public function pageLinksUseTheFrontendBaseAndFileLinksTheTypo3Host(): void
    {
        $markDefs = $this->json($this->request('http://localhost/_api/headless_content/1'))['bodytext'][1]['markDefs'];

        self::assertSame([
            'https://www.example.org/app/about',
            // A root-relative link is relative to the frontend host.
            'https://www.example.org/contact',
            'http://localhost/fileadmin/brochure.pdf',
            'mailto:info@example.org',
        ], array_column($markDefs, 'href'));

        self::assertSame('https://www.example.org/app/about', $this->json($this->request('http://localhost/_api/headless_content/7'))['header_link']['href']);
        self::assertSame('https://www.example.org/app/de/ueber-uns', $this->json($this->request('http://localhost/de/_api/headless_content/7'))['header_link']['href']);
    }

    #[Test]
    public function redirectTargetsOnTheSiteUseTheFrontendBase(): void
    {
        self::assertSame(
            ['url' => 'https://www.example.org/app/about', 'statusCode' => 301],
            $this->json($this->request('http://localhost/_api/headless_pages?path=/old-about'))['redirect'],
        );
        self::assertSame(
            ['url' => 'https://example.org/moved', 'statusCode' => 307],
            $this->json($this->request('http://localhost/_api/headless_pages?path=/shortcuts/moved'))['redirect'],
        );
    }

    #[Test]
    public function redirectTargetsToFilesStayOnTypo3(): void
    {
        $connection = $this->get(\TYPO3\CMS\Core\Database\ConnectionPool::class)->getConnectionForTable('sys_redirect');
        foreach (['/fileadmin/brochure.pdf', 't3://file?uid=1'] as $index => $target) {
            $connection->insert('sys_redirect', ['source_host' => '*', 'source_path' => '/file-' . $index, 'target' => $target, 'target_statuscode' => 301]);
        }
        foreach ([0, 1] as $index) {
            self::assertSame('http://localhost/fileadmin/brochure.pdf', $this->json($this->request('http://localhost/_api/headless_pages?path=/file-' . $index))['redirect']['url']);
        }
    }

    #[Test]
    public function thePathLookupTakesPathsBelowTheLanguageBase(): void
    {
        self::assertSame([2], array_column($this->json($this->request('http://localhost/de/_api/headless_pages?path=/ueber-uns'))['hydra:member'], 'uid'));
    }

    #[Test]
    public function pageLinksOfASiteBaseWithoutHostUseTheFrontendBase(): void
    {
        $configFile = $this->instancePath . '/typo3conf/sites/scheme-less/config.yaml';
        file_put_contents($configFile, str_replace("base: '//scheme-less.localhost/'", "base: '/host-less/'", (string)file_get_contents($configFile)));
        file_put_contents(\dirname($configFile) . '/settings.yaml', Yaml::dump(['tca_api_headless' => ['frontendBase' => self::FRONTEND_BASE]]));
        foreach (['pages_sites', 'pages_frontend_base'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }

        // A site base without host matches any host; another one avoids the site "main".
        $page = $this->json($this->request('http://cms.localhost/host-less/_api/headless_pages/520'));

        self::assertSame('https://www.example.org/app/', $page['canonical_link']['href']);
        self::assertSame(['https://www.example.org/app/', 'https://www.example.org/app/host-less'], array_column($page['breadcrumbs'], 'url'));
    }

    #[Test]
    public function aSiteWithoutFrontendBaseKeepsItsBase(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_sites.csv');

        self::assertSame('http://navigation-only.localhost/', $this->json($this->request('http://navigation-only.localhost/_api/headless_navigation/505'))['url']);
    }
}
