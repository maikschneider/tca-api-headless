<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Dispatcher\RequestContext;
use MaikSchneider\TcaApi\Enum\AccessRole;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApiHeadless\Composition\PageAccess;
use MaikSchneider\TcaApiHeadless\Composition\RecordReader;
use MaikSchneider\TcaApiHeadless\Navigation\PageTree;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use MaikSchneider\TcaApiHeadless\Sitemap\RecordSitemap;
use MaikSchneider\TcaApiHeadless\Sitemap\SitemapReader;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The record sitemap "events" of the fixture headless_calendar (EventSitemap):
 * the events of the calendar_events resource with the URLs of the event detail
 * page 1903. Event 1900 "Concert" has a German translation 1910, 1901 is for
 * members only (fe_users 1), 1902 is hidden and 1903 starts on 2030-01-01.
 */
final class RecordSitemapTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_calendar',
    ];

    // Copied in setUp() instead, to change the settings of the site in a test.
    protected array $pathsToLinkInTestInstance = [];

    private const API = 'http://calendar.localhost/_api/headless_sitemap';

    private const GERMAN_API = 'http://calendar.localhost/de/_api/headless_sitemap';

    protected function setUp(): void
    {
        parent::setUp();

        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Calendar/calendar.csv');
        $this->getConnectionPool()->getConnectionForTable('tx_headlesscalendar_event')->update('tx_headlesscalendar_event', ['tstamp' => 1765000000], ['uid' => 1900]);
    }

    #[Test]
    public function theIndexListsThePagesAndTheEvents(): void
    {
        self::assertSame(
            [['sitemap' => 'pages', 'page' => 1], ['sitemap' => 'events', 'page' => 1]],
            array_map(static fn (array $entry): array => array_diff_key($entry, ['lastModified' => true]), $this->json($this->fetch(self::API))['sitemaps']),
        );
        self::assertSame(
            ['http://calendar.localhost/sitemap.xml?sitemap=pages&page=1', 'http://calendar.localhost/sitemap.xml?sitemap=events&page=1'],
            self::xmlLocs($this->fetch(self::API . '?format=xml')),
        );
    }

    #[Test]
    public function theEventsTheVisitorMaySeeAreListedWithTheirDetailUrl(): void
    {
        self::assertSame(
            [['loc' => 'http://calendar.localhost/event/concert', 'lastModified' => date(DATE_ATOM, 1765000000), 'changefreq' => null, 'priority' => 0.5]],
            $this->json($this->fetch(self::API . '?sitemap=events'))['urls'],
        );
        self::assertSame(
            ['http://calendar.localhost/event/concert', 'http://calendar.localhost/event/members-evening'],
            array_column($this->json($this->fetch(self::API . '?sitemap=events', 1))['urls'], 'loc'),
        );

        $this->moveClockTo(1893456000 + 60);
        self::assertSame(
            ['http://calendar.localhost/event/concert', 'http://calendar.localhost/event/festival'],
            array_column($this->json($this->fetch(self::API . '?sitemap=events'))['urls'], 'loc'),
        );
    }

    #[Test]
    public function aLanguageListsTheEventsInThatLanguageLikeEXTseo(): void
    {
        // German falls back to English, but only translated events are German pages.
        self::assertSame(
            ['http://calendar.localhost/de/veranstaltung/konzert'],
            array_column($this->json($this->fetch(self::GERMAN_API . '?sitemap=events', 1))['urls'], 'loc'),
        );
    }

    #[Test]
    #[DataProvider('formats')]
    public function xmlAndJsonListTheSameEventsOnTheFrontendBase(string $api): void
    {
        $this->changeSite('settings.yaml', static fn (array $settings): array => array_replace_recursive($settings, ['tca_api_headless' => ['frontendBase' => 'https://www.example.org/app/']]));

        $urls = array_column($this->json($this->fetch($api . '?sitemap=events'))['urls'], 'loc');
        self::assertSame([str_starts_with($api, self::GERMAN_API) ? 'https://www.example.org/app/de/veranstaltung/konzert' : 'https://www.example.org/app/event/concert'], $urls);
        self::assertSame($urls, self::xmlLocs($this->fetch($api . '?sitemap=events&format=xml')));
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function formats(): \Generator
    {
        yield 'English' => [self::API];
        yield 'German' => [self::GERMAN_API];
    }

    #[Test]
    public function aSiteThatDoesNotServeTheResourceHasNoSitemapOfIt(): void
    {
        $this->changeSite('settings.yaml', static fn (array $settings): array => array_replace_recursive($settings, ['tca_api' => ['allowedResources' => 'headless_pages,headless_sitemap']]));

        self::assertSame(['pages'], array_column($this->json($this->fetch(self::API))['sitemaps'], 'sitemap'));
        self::assertSame(404, $this->fetch(self::API . '?sitemap=events')->getStatusCode());
    }

    #[Test]
    public function aResourceThatNotAnyoneMayListHasNoSitemap(): void
    {
        $raw = require __DIR__ . '/../Fixtures/Extensions/headless_calendar/Configuration/TcaApi/CalendarEvents.php';
        $raw['security'] = ['list' => AccessRole::FE_USER];
        $this->get(ApiRegistry::class)->register('calendar_events', ApiDefinition::fromArray($raw));

        self::assertSame(['pages'], $this->reader('events', 'calendar_events')->keys($this->calendarContext()));
    }

    #[Test]
    public function aNumericNameIsAName(): void
    {
        self::assertSame(['pages', '123'], $this->reader('123', 'calendar_events')->keys($this->calendarContext()));
    }

    #[Test]
    public function theOpenApiDocumentNamesTheSitemapsAndTheResponsesMatchIt(): void
    {
        $document = $this->openApiDocument('calendar');

        self::assertSame(['pages', 'events'], $document['components']['schemas']['HeadlessSitemapUrls']['properties']['sitemap']['enum']);
        self::assertMatchesSchema($document, 'HeadlessSitemapRead', $this->fetch(self::API));
        self::assertMatchesSchema($document, 'HeadlessSitemapRead', $this->fetch(self::GERMAN_API . '?sitemap=events'));
    }

    #[Test]
    #[DataProvider('misconfiguredSitemaps')]
    public function aMisconfiguredRecordSitemapIsRejected(string $key, string $resource, int $code): void
    {
        $reader = $this->reader($key, $resource);

        $this->expectExceptionCode($code);
        $reader->keys($this->calendarContext());
    }

    /**
     * @return \Generator<string, array{string, string, int}>
     */
    public static function misconfiguredSitemaps(): \Generator
    {
        yield 'the name of the pages sitemap' => ['pages', 'calendar_events', 1797200001];
        yield 'a name with a slash' => ['events/all', 'calendar_events', 1797200001];
        yield 'an unknown resource' => ['news', 'news', 1797200002];
    }

    /**
     * A reader of one record sitemap, for keys(), which reads only the record
     * sitemaps and the registry.
     */
    private function reader(string $key, string $resource): SitemapReader
    {
        $sitemap = new class($key, $resource) implements RecordSitemap {
            public function __construct(private readonly string $key, private readonly string $resource)
            {
            }

            public function key(): string
            {
                return $this->key;
            }

            public function resource(): string
            {
                return $this->resource;
            }

            public function urlProperty(): string
            {
                return 'url';
            }
        };

        return new SitemapReader(
            [$sitemap],
            $this->get(ApiRegistry::class),
            self::unused(RecordReader::class),
            self::unused(PageAccess::class),
            self::unused(PageTree::class),
            self::unused(PageRepository::class),
            self::unused(FrontendBase::class),
            self::unused(ConnectionPool::class),
            self::unused(TcaSchemaFactory::class),
            self::unused(Context::class),
        );
    }

    private function calendarContext(): RequestContext
    {
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('calendar');

        return new RequestContext($site->getSettings(), new ServerRequest('http://calendar.localhost/_api/headless_sitemap'));
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private static function unused(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function changeSite(string $file, callable $change): void
    {
        $path = $this->instancePath . '/typo3conf/sites/calendar/' . $file;
        file_put_contents($path, Yaml::dump($change(Yaml::parseFile($path)), 4));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }

    private function fetch(string $url, ?int $frontendUserId = null): ResponseInterface
    {
        $context = new InternalRequestContext();
        if ($frontendUserId !== null) {
            $context = $context->withFrontendUserId($frontendUserId);
        }

        return $this->executeFrontendSubRequest(new InternalRequest($url), $context);
    }

    /**
     * @return list<string>
     */
    private static function xmlLocs(ResponseInterface $response): array
    {
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $locs = [];
        foreach ((new \SimpleXMLElement(trim((string)$response->getBody())))->children() as $entry) {
            $locs[] = (string)$entry->loc;
        }

        return $locs;
    }
}
