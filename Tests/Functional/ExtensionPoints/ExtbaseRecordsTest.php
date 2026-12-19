<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApiHeadless\Processing\RouteProcessor;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The recipe for custom Extbase records, end to end with the fixture
 * headless_calendar: the calendar_events resource lists, filters and shows the
 * events, links each to the event detail page of the site setting
 * headless_calendar.detailPage (1903, German "/veranstaltung") through its route
 * enhancer, the path lookup sends the event of a detail URL, and the content type
 * calendar_events embeds them. Event 1900 "Concert" has a German translation, 1901
 * is for members only (fe_users 1); German falls back to English.
 */
final class ExtbaseRecordsTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_calendar',
    ];

    // Copied in setUp() instead, to change the settings of the site in a test.
    protected array $pathsToLinkInTestInstance = [];

    private const API = 'http://calendar.localhost/_api/';

    private const GERMAN_API = 'http://calendar.localhost/de/_api/';

    protected function setUp(): void
    {
        parent::setUp();

        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Calendar/calendar.csv');
    }

    #[Test]
    public function aListedRecordLinksToItsDetailUrlWhoseLookupLeadsBackToTheRecord(): void
    {
        $concert = $this->json($this->fetch(self::API . 'calendar_events'))['hydra:member'][0];
        self::assertSame('http://calendar.localhost/event/concert', $concert['url']);

        $plugin = $this->lookup(self::API, '/event/concert')['plugins']['headlesscalendar_eventdetail'];
        self::assertSame(['@type' => 'CalendarEvent', '@id' => '/_api/calendar_events/1900', 'uid' => 1900], $plugin['event']);
        self::assertSame($concert, $this->json($this->fetch('http://calendar.localhost' . $plugin['event']['@id'])));
    }

    #[Test]
    public function onlyTheAllowlistedColumnsAreSent(): void
    {
        $concert = $this->json($this->fetch(self::API . 'calendar_events/1900'));

        self::assertSame(
            ['@type', '@id', 'uid', 'title', 'starts_at', 'description', 'link', 'image', 'location', 'categories', 'summary', 'bookingUrl', 'url'],
            array_keys($concert),
        );
    }

    #[Test]
    public function theDeclaredFiltersNarrowTheRecordsTheVisitorMaySee(): void
    {
        self::assertSame(['Concert'], $this->titles(self::API . 'calendar_events?filters[categories]=1901'));
        $later = self::API . 'calendar_events?filters[starts_at][gte]=1925000000';
        self::assertSame([], $this->titles($later));
        self::assertSame(["Members' evening"], $this->titles($later, 1));
        // A column without a filter can't be filtered by.
        self::assertSame(['Concert'], $this->titles(self::API . 'calendar_events?filters[title]=Festival'));
    }

    #[Test]
    public function aTranslationIsListedLinkedAndLookedUpInItsLanguage(): void
    {
        $events = $this->json($this->fetch(self::GERMAN_API . 'calendar_events', 1))['hydra:member'];
        self::assertSame(['Konzert', "Members' evening"], array_column($events, 'title'));
        self::assertSame(
            ['http://calendar.localhost/de/veranstaltung/konzert', 'http://calendar.localhost/de/veranstaltung/members-evening'],
            array_column($events, 'url'),
        );

        $plugin = $this->lookup(self::GERMAN_API, '/veranstaltung/konzert')['plugins']['headlesscalendar_eventdetail'];
        self::assertSame(1900, $plugin['event']['uid']);
        self::assertSame($events[0], $this->json($this->fetch('http://calendar.localhost/de' . $plugin['event']['@id'], 1)));
    }

    #[Test]
    public function theContentTypeEmbedsTheRecordsWithTheirUrls(): void
    {
        $page = $this->json($this->fetch(self::GERMAN_API . 'headless_pages/1900'));

        self::assertSame(['http://calendar.localhost/de/veranstaltung/konzert'], array_column($page['regions']['main'][0]['tx_headlesscalendar_events'], 'url'));
    }

    #[Test]
    public function theUrlIsOnTheFrontendBase(): void
    {
        $this->changeSite('settings.yaml', static fn (array $settings): array => array_replace_recursive($settings, ['tca_api_headless' => ['frontendBase' => 'https://www.example.org/app/']]));

        self::assertSame(
            'https://www.example.org/app/de/veranstaltung/konzert',
            $this->json($this->fetch(self::GERMAN_API . 'calendar_events/1900'))['url'],
        );

        // A route asking for a relative URL too, wherever the API is requested.
        $site = GeneralUtility::makeInstance(SiteFinder::class)->getSiteByIdentifier('calendar');
        $request = (new ServerRequest('http://api.example.org/de/_api/calendar_events/1900'))
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getLanguageById(1))
            ->withAttribute('normalizedParams', new NormalizedParams(['HTTP_HOST' => 'api.example.org'], [], '', ''));
        $column = ColumnDefinition::fromArray(['route' => ['pid' => 1903, 'absolute' => false]]);
        self::assertSame(
            'https://www.example.org/app/de/veranstaltung',
            GeneralUtility::makeInstance(RouteProcessor::class)->process(null, $column, ['request' => $request, 'rawRow' => []]),
        );
    }

    #[Test]
    public function aSiteBaseWithoutHostGivesUrlsOnTheRequestHost(): void
    {
        $this->changeSite('config.yaml', static fn (array $config): array => ['base' => '/'] + $config);

        self::assertSame(
            'http://calendar.localhost/de/veranstaltung/konzert',
            $this->json($this->fetch(self::GERMAN_API . 'calendar_events/1900'))['url'],
        );
    }

    #[Test]
    public function theOpenApiDocumentTypesTheUrlAndTheResponsesMatchIt(): void
    {
        $document = $this->openApiDocument('calendar');
        $schemas = $document['components']['schemas'];
        $url = $schemas['CalendarEventRead']['properties']['url'];

        self::assertSame(['string', 'null'], array_column($url['oneOf'], 'type'));
        self::assertSame('uri', $url['oneOf'][0]['format']);
        self::assertSame($url, $schemas['HeadlessContentCalendarEventsRead']['properties']['tx_headlesscalendar_events']['items']['properties']['url']);
        self::assertMatchesSchema($document, 'CalendarEventCollection', $this->fetch(self::GERMAN_API . 'calendar_events?filters[categories]=1901', 1));
        self::assertMatchesSchema($document, 'CalendarEventRead', $this->fetch(self::GERMAN_API . 'calendar_events/1900'));
        self::assertMatchesSchema($document, 'HeadlessPagesCollection', $this->fetch(self::GERMAN_API . 'headless_pages?path=/veranstaltung/konzert'));
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function changeSite(string $file, callable $change): void
    {
        $path = $this->instancePath . '/typo3conf/sites/calendar/' . $file;
        file_put_contents($path, Yaml::dump($change(Yaml::parseFile($path)), 4));
        GeneralUtility::makeInstance(CacheManager::class)->getCache('core')->flush();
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
     * @return array<string, mixed>
     */
    private function lookup(string $api, string $path): array
    {
        $members = $this->json($this->fetch($api . 'headless_pages?path=' . rawurlencode($path)))['hydra:member'];
        self::assertCount(1, $members);

        return $members[0];
    }

    /**
     * @return list<string>
     */
    private function titles(string $url, ?int $frontendUserId = null): array
    {
        return array_column($this->json($this->fetch($url, $frontendUserId))['hydra:member'], 'title');
    }
}
