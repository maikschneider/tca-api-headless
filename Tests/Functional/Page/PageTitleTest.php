<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Composition\LanguageVersions;
use MaikSchneider\TcaApiHeadless\PageTitle\PageTitle;
use MaikSchneider\TcaApiHeadless\PageTitle\PageTitleProviders;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Page\Fixture\FixedTitleProvider;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Page\Fixture\TypoScriptTitleProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\PageTitle\RecordPageTitleProvider;
use TYPO3\CMS\Core\Service\DependencyOrderingService;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Seo\PageTitle\SeoTitlePageTitleProvider;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The title of pages 40 and 41 (with seo_title) of Fixtures/pages_meta.csv and
 * the German translation 45 of page 40, compared with the <title> the frontend
 * renders for them with the providers of core and EXT:seo.
 */
final class PageTitleTest extends AbstractApiTestCase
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
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_meta.csv');
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function pages(): array
    {
        return [
            'title' => ['/_api/headless_pages/40', '/meta-defaults', 'Meta defaults'],
            'seo_title' => ['/_api/headless_pages/41', '/meta-explicit', 'Explicit SEO title'],
            'translation' => ['/de/_api/headless_pages/40', '/de/meta-standard', 'Meta Standard'],
        ];
    }

    #[Test]
    #[DataProvider('pages')]
    public function withoutWebsiteTitleTheDocumentTitleIsThePageTitle(string $api, string $path, string $title): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript']);

        $meta = $this->meta($api);

        self::assertSame(['page' => $title, 'document' => $title], $meta['title']);
        self::assertSame($title, $meta['schema']['name']);
        self::assertArrayNotHasKey('name', $meta['schema']['isPartOf']);
        self::assertSame($this->frontendTitle($path), $meta['title']['document']);
    }

    #[Test]
    #[DataProvider('pages')]
    public function theWebsiteTitleOfTheLanguageComesFirstLikeInTheFrontend(string $api, string $path, string $title): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript']);
        $this->changeConfiguration(static function (array $configuration): array {
            $configuration['websiteTitle'] = ' Example ';
            $configuration['languages'][1]['websiteTitle'] = 'Beispiel';
            return $configuration;
        });

        $meta = $this->meta($api);
        $websiteTitle = str_starts_with($path, '/de/') ? 'Beispiel' : 'Example';

        self::assertSame($websiteTitle . ': ' . $title, $meta['title']['document']);
        self::assertSame($this->frontendTitle($path), $meta['title']['document']);
        self::assertSame($websiteTitle, $meta['schema']['isPartOf']['name']);
    }

    #[Test]
    public function aWebsiteTitleOfZeroIsAWebsiteTitle(): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript']);
        $this->changeConfiguration(static function (array $configuration): array {
            $configuration['websiteTitle'] = 'Example';
            $configuration['languages'][0]['websiteTitle'] = ' 0 ';
            return $configuration;
        });

        $meta = $this->meta('/_api/headless_pages/40');

        self::assertSame('0: Meta defaults', $meta['title']['document']);
        self::assertSame($this->frontendTitle('/meta-defaults'), $meta['title']['document']);
        self::assertSame('0', $meta['schema']['isPartOf']['name']);
    }

    #[Test]
    #[DataProvider('pages')]
    public function separatorAndOrderComeFromTheSiteSettings(string $api, string $path, string $title): void
    {
        $this->setUpFrontendRootPage(1, [
            'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript',
            'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page-title-first.typoscript',
        ]);
        $this->changeConfiguration(static function (array $configuration): array {
            $configuration['websiteTitle'] = 'Example';
            $configuration['languages'][1]['websiteTitle'] = 'Beispiel';
            return $configuration;
        });
        $this->changeSettings(['tca_api_headless' => ['pageTitle' => ['separator' => ' | ', 'titleFirst' => true]]]);

        $document = $this->meta($api)['title']['document'];

        self::assertSame($title . ' | ' . (str_starts_with($path, '/de/') ? 'Beispiel' : 'Example'), $document);
        self::assertSame($this->frontendTitle($path), $document);
    }

    #[Test]
    public function theLookupCarriesTheTitleOfTheUrl(): void
    {
        $this->changeConfiguration(static function (array $configuration): array {
            $configuration['websiteTitle'] = 'Example';
            return $configuration;
        });

        $member = $this->json($this->request('http://localhost/_api/headless_pages?path=/meta-explicit'))['hydra:member'][0];

        self::assertSame(['page' => 'Explicit SEO title', 'document' => 'Example: Explicit SEO title'], $member['title']);
    }

    #[Test]
    public function theProvidersAreOrderedByBeforeAndAfterAndTheFirstTitleWins(): void
    {
        $providers = $this->providers([
            // Unknown identifiers don't matter.
            ['identifier' => 'between', 'after' => 'seo, unknown', 'before' => 'record', 'title' => 'Between'],
            ['identifier' => 'record', 'class' => RecordPageTitleProvider::class],
            ['identifier' => 'seo', 'before' => 'record', 'class' => SeoTitlePageTitleProvider::class],
        ]);

        self::assertSame(['seo', 'between', 'record'], array_keys($providers->ordered()));
        // Page 40 has no seo_title: an empty title passes on to the next provider.
        self::assertSame('Explicit SEO title', $this->pageTitle($providers, 41)['page']);
        self::assertSame('Between', $this->pageTitle($providers, 40)['page']);
    }

    #[Test]
    public function withoutAnyTitleTheDocumentTitleIsTheWebsiteTitle(): void
    {
        $this->changeConfiguration(static function (array $configuration): array {
            $configuration['websiteTitle'] = 'Example';
            return $configuration;
        });

        self::assertSame(['page' => '', 'document' => 'Example'], $this->pageTitle($this->providers([['identifier' => 'none', 'title' => '']]), 40));
    }

    #[Test]
    public function aProviderThatNeedsTheFrontendRendererFailsExplicitly(): void
    {
        $providers = $this->providers([['identifier' => 'typoscript', 'class' => TypoScriptTitleProvider::class]]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(1797100003);
        $this->expectExceptionMessage('Page title provider "typoscript" (' . TypoScriptTitleProvider::class . ') failed');

        $this->pageTitle($providers, 40);
    }

    /**
     * @return array<string, array{list<array<string, mixed>>, string}>
     */
    public static function misconfiguredProviders(): array
    {
        return [
            'no identifier' => [[['title' => 'A']], 'its tag "tca_api_headless.page_title_provider" needs an "identifier".'],
            'empty identifier' => [[['identifier' => '', 'title' => 'A']], 'needs an "identifier".'],
            'identifier twice' => [[['identifier' => 'a', 'title' => 'A'], ['identifier' => 'a', 'title' => 'B']], 'the identifier "a" belongs to service "provider0" already.'],
            'before as a list' => [[['identifier' => 'a', 'before' => ['b'], 'title' => 'A']], '"before" must be a comma-separated list of identifiers.'],
            'no page title provider' => [[['identifier' => 'a', 'class' => \stdClass::class]], 'it doesn\'t implement TYPO3\CMS\Core\PageTitle\PageTitleProviderInterface.'],
        ];
    }

    /**
     * @param list<array<string, mixed>> $tags
     */
    #[Test]
    #[DataProvider('misconfiguredProviders')]
    public function aMisconfiguredProviderIsRejected(array $tags, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1797100001);
        $this->expectExceptionMessage($message);

        $this->providers($tags)->ordered();
    }

    #[Test]
    public function theResponsesMatchTheOpenApiDocument(): void
    {
        $document = $this->openApiDocument('main');

        self::assertSame(['page', 'document'], $document['components']['schemas']['HeadlessPagesTitle']['required']);
        self::assertSame('title', $document['components']['schemas']['HeadlessPagesMeta']['required'][0]);
        self::assertContains('title', $document['components']['schemas']['HeadlessPagesLookup']['required']);
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://localhost/_api/headless_pages/41'));
        self::assertMatchesSchema($document, 'HeadlessPagesCollection', $this->request('http://localhost/_api/headless_pages?path=/meta-explicit'));
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(string $path): array
    {
        $response = $this->request('http://localhost' . $path);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response)['meta'];
    }

    private function frontendTitle(string $path): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $path));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, preg_match('#<title>(.*?)</title>#s', (string)$response->getBody(), $match), (string)$response->getBody());

        return html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_HTML5);
    }

    /**
     * Providers registered like the tags of PageTitleProviderPass: each with
     * a "class" or a fixed "title".
     *
     * @param list<array<string, mixed>> $tags
     */
    private function providers(array $tags): PageTitleProviders
    {
        $services = [];
        $serviceTags = [];
        foreach ($tags as $index => $tag) {
            $service = 'provider' . $index;
            $title = $tag['title'] ?? null;
            $class = $tag['class'] ?? null;
            $services[$service] = static fn (): object => \is_string($class) ? new $class() : new FixedTitleProvider((string)$title);
            $serviceTags[] = ['service' => $service, 'identifier' => $tag['identifier'] ?? null, 'before' => $tag['before'] ?? null, 'after' => $tag['after'] ?? null];
        }

        return new PageTitleProviders(new ServiceLocator($services), $this->get(DependencyOrderingService::class), $serviceTags);
    }

    /**
     * @return array{page: string, document: string}
     */
    private function pageTitle(PageTitleProviders $providers, int $pageUid): array
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('main');
        $request = (new ServerRequest('http://localhost/'))
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getDefaultLanguage());

        return (new PageTitle($providers, $this->get(LanguageVersions::class)))->of($pageUid, $request);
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
     * @param \Closure(array<string, mixed>): array<string, mixed> $change
     */
    private function changeConfiguration(\Closure $change): void
    {
        $file = $this->instancePath . '/typo3conf/sites/main/config.yaml';
        file_put_contents($file, Yaml::dump($change(Yaml::parseFile($file)), 99, 2));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }
}
