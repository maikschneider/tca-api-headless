<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Sitemap;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The sitemaps of the site "main" (http://localhost/): the pages of
 * Fixtures/pages*.csv in English, German (strict), French (free), Spanish (free,
 * falling back to English) and Italian (fallback), compared with EXT:seo's XML
 * sitemap of the TYPO3 frontend and the pages that frontend serves.
 */
final class SitemapTest extends AbstractApiTestCase
{
    // Copied in setUp() instead, to change the settings of the site in a test.
    protected array $pathsToLinkInTestInstance = [];

    private const LANGUAGES = ['' => 'English', 'de/' => 'German', 'fr/' => 'French', 'es/' => 'Spanish', 'it/' => 'Italian'];

    protected function setUp(): void
    {
        parent::setUp();

        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        // The site configuration of an earlier test would outlive its copy.
        $this->get(CacheManager::class)->getCache('core')->flush();
        foreach (['fe_groups', 'fe_users', 'pages_access', 'pages_meta', 'pages_languages', 'pages_error'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        // EXT:seo's XML sitemap with the defaults of its site set.
        $this->setUpFrontendRootPage(1, [
            'EXT:seo/Configuration/TypoScript/XmlSitemap/setup.typoscript',
            'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript',
        ], [
            'constants' => implode("\n", [
                'plugin.tx_seo.settings.xmlSitemap.sitemaps.pages.excludedDoktypes = 3, 4, 6, 7, 199, 254',
                'plugin.tx_seo.settings.xmlSitemap.sitemaps.pages.excludePagesRecursive =',
                "plugin.tx_seo.settings.xmlSitemap.sitemaps.pages.additionalWhere = {#no_index} = 0 AND {#canonical_link} = ''",
            ]),
        ]);
    }

    #[Test]
    #[DataProvider('languages')]
    public function thePagesSitemapListsThePagesOfEXTseoThatTheApiDelivers(string $language): void
    {
        // A French root page, without which the frontend serves no French sitemap.
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', ['uid' => 870, 'pid' => 0, 'title' => 'Accueil', 'slug' => '/', 'doktype' => 1, 'is_siteroot' => 1, 'sys_language_uid' => 2, 'l10n_parent' => 1]);
        $native = $this->nativeSitemapUrls($language);
        $delivered = array_values(array_filter($native, fn (string $url): bool => $this->isDelivered($url, $language)));
        sort($delivered);

        $urls = $this->locs($this->json($this->fetch($language . '_api/headless_sitemap?sitemap=pages')));
        sort($urls);

        self::assertNotSame([], $urls);
        self::assertSame($delivered, $urls);
        // Every one of them is a page of the TYPO3 frontend too.
        foreach ($urls as $url) {
            self::assertSame(200, $this->executeFrontendSubRequest(new InternalRequest($url))->getStatusCode(), $url);
        }
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function languages(): \Generator
    {
        foreach (self::LANGUAGES as $prefix => $name) {
            yield $name => [$prefix];
        }
    }

    #[Test]
    public function translationsNoIndexAndVisibilityDecide(): void
    {
        $english = $this->locs($this->json($this->fetch('_api/headless_sitemap?sitemap=pages')));
        self::assertContains('http://localhost/', $english);
        self::assertContains('http://localhost/translated', $english);
        self::assertContains('http://localhost/meta-defaults', $english);
        self::assertContains('http://localhost/access/hide-at-login', $english);
        foreach (['/storage', '/not-indexed', '/meta-explicit', '/hidden-from-search', '/no-default', '/access/members', '/access/partners/page', '/access/hidden-section/page', '/access/scheduled-section/page', '/other-page'] as $absent) {
            self::assertNotContains('http://localhost' . $absent, $english, $absent);
        }

        $german = $this->locs($this->json($this->fetch('de/_api/headless_sitemap?sitemap=pages')));
        self::assertContains('http://localhost/de/uebersetzt', $german);
        self::assertContains('http://localhost/de/ohne-standard', $german);
        self::assertNotContains('http://localhost/de/untranslated', $german);
        self::assertNotContains('http://localhost/de/verborgene-uebersetzung', $german);
        // The translation has a canonical URL of its own.
        self::assertNotContains('http://localhost/de/eigene-kanonische', $german);
        self::assertContains('http://localhost/own-canonical', $english);

        $spanish = $this->locs($this->json($this->fetch('es/_api/headless_sitemap?sitemap=pages')));
        self::assertContains('http://localhost/es/untranslated', $spanish);
        self::assertNotContains('http://localhost/es/translated-only', $spanish);
    }

    #[Test]
    public function aTranslationWithNoIndexIsLeftOutInItsLanguage(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['no_index' => 1], ['uid' => 850]);

        self::assertNotContains('http://localhost/de/uebersetzt', $this->locs($this->json($this->fetch('de/_api/headless_sitemap?sitemap=pages'))));
        self::assertContains('http://localhost/translated', $this->locs($this->json($this->fetch('_api/headless_sitemap?sitemap=pages'))));
        self::assertContains('http://localhost/fr/traduit', $this->locs($this->json($this->fetch('fr/_api/headless_sitemap?sitemap=pages'))));
    }

    #[Test]
    public function aTranslationWhoseConditionIsNullIsLeftOut(): void
    {
        $this->changeSettings(['seo' => ['sitemap' => ['pages' => ['additionalWhere' => "NULLIF({#title}, 'Übersetzt') <> 'Never'"]]]]);

        self::assertNotContains('http://localhost/de/uebersetzt', $this->locs($this->json($this->fetch('de/_api/headless_sitemap?sitemap=pages'))));
        self::assertContains('http://localhost/de/ueber-uns', $this->locs($this->json($this->fetch('de/_api/headless_sitemap?sitemap=pages'))));
        self::assertContains('http://localhost/translated', $this->locs($this->json($this->fetch('_api/headless_sitemap?sitemap=pages'))));
    }

    #[Test]
    public function aMemberFindsThePagesOfItsGroups(): void
    {
        $context = (new InternalRequestContext())->withFrontendUserId(1);
        $urls = $this->locs($this->json($this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_sitemap?sitemap=pages'), $context)));

        self::assertContains('http://localhost/access/members', $urls);
        self::assertContains('http://localhost/access/any-login', $urls);
        self::assertNotContains('http://localhost/access/hide-at-login', $urls);
    }

    #[Test]
    public function theSeoSiteSettingsSelectThePages(): void
    {
        $this->changeSettings([
            'seo' => ['sitemap' => ['pages' => [
                'excludePagesRecursive' => '400',
                'excludedDoktypes' => '254',
                'additionalWhere' => '{#uid} <> 2',
            ]]],
        ]);

        $urls = $this->locs($this->json($this->fetch('_api/headless_sitemap?sitemap=pages')));

        self::assertNotContains('http://localhost/about', $urls);
        self::assertSame([], array_filter($urls, static fn (string $url): bool => str_starts_with($url, 'http://localhost/access')));
        // Without the condition of the default, pages with no_index or an own canonical URL are listed too.
        self::assertContains('http://localhost/not-indexed', $urls);
        self::assertContains('http://localhost/meta-explicit', $urls);
    }

    #[Test]
    public function aPageListsLastModificationChangeFrequencyAndPriority(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update(
            'pages',
            ['SYS_LASTCHANGED' => 1765000000, 'tstamp' => 1764000000, 'sitemap_changefreq' => 'weekly', 'sitemap_priority' => 0.8],
            ['uid' => 2],
        );
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['tstamp' => 1764000000, 'sitemap_priority' => 0], ['uid' => 800]);

        $urls = array_column($this->json($this->fetch('_api/headless_sitemap?sitemap=pages'))['urls'], null, 'loc');

        self::assertSame(['loc' => 'http://localhost/about', 'lastModified' => date(DATE_ATOM, 1765000000), 'changefreq' => 'weekly', 'priority' => 0.8], $urls['http://localhost/about']);
        self::assertSame(['loc' => 'http://localhost/translated', 'lastModified' => date(DATE_ATOM, 1764000000), 'changefreq' => null, 'priority' => 0], $urls['http://localhost/translated']);
        self::assertNull($urls['http://localhost/']['lastModified']);

        $xml = (string)$this->fetch('_api/headless_sitemap?sitemap=pages&format=xml')->getBody();
        self::assertStringContainsString('<url><loc>http://localhost/about</loc><lastmod>' . date(DATE_ATOM, 1765000000) . '</lastmod><changefreq>weekly</changefreq><priority>0.8</priority></url>', $xml);
        // Like EXT:seo, a priority of 0 is left out.
        self::assertStringContainsString('<url><loc>http://localhost/translated</loc><lastmod>' . date(DATE_ATOM, 1764000000) . '</lastmod></url>', $xml);
    }

    #[Test]
    #[DataProvider('languages')]
    public function xmlAndJsonListTheSameUrls(string $language): void
    {
        $response = $this->fetch($language . '_api/headless_sitemap?sitemap=pages&format=xml');
        self::assertSame('application/xml; charset=utf-8', $response->getHeaderLine('Content-Type'));
        $urlset = self::xml($response, 'urlset');

        self::assertSame($this->locs($this->json($this->fetch($language . '_api/headless_sitemap?sitemap=pages'))), self::xmlLocs($urlset));
    }

    #[Test]
    public function theIndexListsEveryPageOfEverySitemap(): void
    {
        $all = $this->locs($this->json($this->fetch('_api/headless_sitemap?sitemap=pages')));
        $this->changeSettings(['tca_api_headless' => ['sitemap' => ['itemsPerPage' => 10]]]);
        $pages = (int)ceil(\count($all) / 10);
        self::assertGreaterThan(1, $pages);

        $index = $this->json($this->fetch('_api/headless_sitemap'));
        self::assertSame(range(1, $pages), array_column($index['sitemaps'], 'page'));
        self::assertSame(array_fill(0, $pages, 'pages'), array_column($index['sitemaps'], 'sitemap'));

        $paged = [];
        for ($page = 1; $page <= $pages; $page++) {
            $data = $this->json($this->fetch('_api/headless_sitemap?sitemap=pages&page=' . $page));
            self::assertSame(['sitemap' => 'pages', 'page' => $page, 'totalPages' => $pages], array_diff_key($data, ['urls' => true]));
            $paged = [...$paged, ...$this->locs($data)];
        }
        self::assertSame($all, $paged);
        self::assertSame(404, $this->request('http://localhost/_api/headless_sitemap?sitemap=pages&page=' . ($pages + 1))->getStatusCode());

        $xml = self::xml($this->fetch('de/_api/headless_sitemap?format=xml'), 'sitemapindex');
        self::assertSame(
            array_map(static fn (int $page): string => 'http://localhost/de/sitemap.xml?sitemap=pages&page=' . $page, range(1, (int)ceil(\count($this->locs($this->json($this->fetch('de/_api/headless_sitemap?sitemap=pages')))) / 10))),
            self::xmlLocs($xml),
        );
    }

    #[Test]
    public function theUrlsAreOnTheFrontendBase(): void
    {
        $this->changeSettings(['tca_api_headless' => ['frontendBase' => 'https://www.example.org/app/']]);

        $urls = $this->locs($this->json($this->fetch('de/_api/headless_sitemap?sitemap=pages')));
        self::assertContains('https://www.example.org/app/de/uebersetzt', $urls);
        self::assertSame([], array_filter($urls, static fn (string $url): bool => !str_starts_with($url, 'https://www.example.org/app/de/')));
        self::assertSame($urls, self::xmlLocs(self::xml($this->fetch('de/_api/headless_sitemap?sitemap=pages&format=xml'), 'urlset')));
        self::assertSame(
            ['https://www.example.org/app/de/sitemap.xml?sitemap=pages&page=1'],
            self::xmlLocs(self::xml($this->fetch('de/_api/headless_sitemap?format=xml'), 'sitemapindex')),
        );
    }

    #[Test]
    #[DataProvider('invalidRequests')]
    public function anInvalidRequestIsRejected(string $query, int $status): void
    {
        self::assertSame($status, $this->request('http://localhost/_api/headless_sitemap' . $query)->getStatusCode());
    }

    /**
     * @return \Generator<string, array{string, int}>
     */
    public static function invalidRequests(): \Generator
    {
        yield 'unknown format' => ['?format=json', 400];
        yield 'page without sitemap' => ['?page=1', 400];
        yield 'page zero' => ['?sitemap=pages&page=0', 400];
        yield 'sitemap as array' => ['?sitemap[]=pages', 400];
        yield 'unknown sitemap' => ['?sitemap=news', 404];
        yield 'page beyond the last' => ['?sitemap=pages&page=2', 404];
    }

    #[Test]
    public function theSitemapIsOffWhereTheSiteTurnsTheAddOnOff(): void
    {
        self::assertSame(404, $this->request('http://other.localhost/_api/headless_sitemap')->getStatusCode());
    }

    #[Test]
    public function theResponsesMatchTheOpenApiDocument(): void
    {
        $document = $this->openApiDocument('main');

        self::assertSame(['pages'], $document['components']['schemas']['HeadlessSitemapIndexEntry']['properties']['sitemap']['enum']);
        self::assertMatchesSchema($document, 'HeadlessSitemapRead', $this->request('http://localhost/_api/headless_sitemap'));
        self::assertMatchesSchema($document, 'HeadlessSitemapRead', $this->request('http://localhost/de/_api/headless_sitemap?sitemap=pages'));
        self::assertMatchesSchema($document, 'HydraError', $this->request('http://localhost/_api/headless_sitemap?sitemap=news'), 404);
    }

    private function fetch(string $path): ResponseInterface
    {
        $response = $this->request('http://localhost/' . $path);
        self::assertSame(200, $response->getStatusCode(), $path . ': ' . $response->getBody());

        return $response;
    }

    /**
     * The URLs of the pages sitemap of EXT:seo in a language, through its sitemap index.
     *
     * @return list<string>
     */
    private function nativeSitemapUrls(string $language): array
    {
        $index = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/' . $language . '?type=1533906435'));
        $urls = [];
        foreach (self::xmlLocs(self::xml($index, 'sitemapindex')) as $sitemap) {
            $urls = [...$urls, ...self::xmlLocs(self::xml($this->executeFrontendSubRequest(new InternalRequest($sitemap)), 'urlset'))];
        }

        return $urls;
    }

    /**
     * Whether the API delivers the page of a URL in the language, to be
     * indexed under that URL: its path lookup finds the page, which is not
     * no_index and has the URL as its canonical URL.
     */
    private function isDelivered(string $url, string $language): bool
    {
        $path = substr((string)parse_url($url, PHP_URL_PATH), \strlen('/' . $language)) ?: '';
        $found = $this->json($this->fetch($language . '_api/headless_pages?path=' . rawurlencode('/' . ltrim($path, '/'))))['hydra:member'];
        if ($found === []) {
            return false;
        }
        $page = $this->json($this->fetch($language . '_api/headless_pages/' . $found[0]['uid']));

        return !$page['no_index'] && $page['meta']['canonical'] === $url;
    }

    /**
     * @param array<string, mixed> $settings merged into the settings of the site "main"
     */
    private function changeSettings(array $settings): void
    {
        $file = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        file_put_contents($file, Yaml::dump(array_replace_recursive(Yaml::parseFile($file), $settings), 99, 2));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }

    /**
     * @param array<string, mixed> $sitemap
     * @return list<string>
     */
    private function locs(array $sitemap): array
    {
        return array_column($sitemap['urls'], 'loc');
    }

    private static function xml(ResponseInterface $response, string $root): \SimpleXMLElement
    {
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $xml = new \SimpleXMLElement(trim((string)$response->getBody()));
        self::assertSame($root, $xml->getName());
        self::assertSame(['' => 'http://www.sitemaps.org/schemas/sitemap/0.9'], array_intersect_key($xml->getNamespaces(), ['' => true]));

        return $xml;
    }

    /**
     * @return list<string>
     */
    private static function xmlLocs(\SimpleXMLElement $xml): array
    {
        $locs = [];
        foreach ($xml->children() as $entry) {
            $locs[] = (string)$entry->loc;
        }

        return $locs;
    }
}
