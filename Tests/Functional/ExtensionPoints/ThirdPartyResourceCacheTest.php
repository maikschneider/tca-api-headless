<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApiHeadless\Tests\Functional\Cache\AbstractCacheTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The response cache for a third-party resource (fixture headless_calendar) on
 * the site "calendar", which turns tca_api_headless.cache.enabled on: edits,
 * new records and scheduled records invalidate the resource's responses and the
 * pages that embed its records.
 */
final class ThirdPartyResourceCacheTest extends AbstractCacheTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_calendar',
    ];

    /** 2030-01-01, when event 1903 starts */
    private const AT = 1893456000;

    private const EVENTS = 'http://calendar.localhost/_api/calendar_events';

    private const PAGE = 'http://calendar.localhost/_api/headless_pages/1900';

    protected function setUp(): void
    {
        parent::setUp();

        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Cache/calendar-settings.yaml' => 'typo3conf/sites/calendar/settings.yaml',
        ]);
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Calendar/calendar.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
        // An hour before event 1903 starts, well within the default cache lifetime of a day.
        $this->moveClockTo(self::AT - 3600);
    }

    #[Test]
    public function editingARecordFlushesTheResourceAndThePagesThatEmbedIt(): void
    {
        $this->warmCalendar(self::EVENTS);
        $this->warmCalendar(self::EVENTS . '/1900');
        $this->warmCalendar(self::PAGE);

        $this->process(['tx_headlesscalendar_event' => [1900 => ['title' => 'Open-air concert']]]);

        self::assertSame(['Open-air concert'], array_column($this->fetchCalendar(self::EVENTS, 'MISS')['hydra:member'], 'title'));
        self::assertSame('Open-air concert', $this->fetchCalendar(self::EVENTS . '/1900', 'MISS')['title']);
        self::assertSame(['Open-air concert'], array_column($this->fetchCalendar(self::PAGE, 'MISS')['regions']['main'][0]['tx_headlesscalendar_events'], 'title'));
    }

    #[Test]
    public function aNewRecordFlushesTheCollection(): void
    {
        $this->warmCalendar(self::EVENTS);

        $this->process(['tx_headlesscalendar_event' => ['NEW1' => ['pid' => 1901, 'title' => 'Matinee']]]);

        self::assertContains('Matinee', array_column($this->fetchCalendar(self::EVENTS, 'MISS')['hydra:member'], 'title'));
    }

    #[Test]
    public function theResourceAndThePagesThatEmbedItExpireWhenARecordStarts(): void
    {
        $this->warmCalendar(self::EVENTS);
        $this->warmCalendar(self::PAGE);

        $this->moveClockTo(self::AT - 60);
        self::assertSame(['Concert'], array_column($this->fetchCalendar(self::EVENTS, 'HIT')['hydra:member'], 'title'));
        self::assertSame(['Concert'], array_column($this->fetchCalendar(self::PAGE, 'HIT')['regions']['main'][0]['tx_headlesscalendar_events'], 'title'));

        $this->moveClockTo(self::AT + 60);
        self::assertSame(['Concert', 'Festival'], array_column($this->fetchCalendar(self::EVENTS, 'MISS')['hydra:member'], 'title'));
        self::assertSame(['Concert', 'Festival'], array_column($this->fetchCalendar(self::PAGE, 'MISS')['regions']['main'][0]['tx_headlesscalendar_events'], 'title'));
    }

    #[Test]
    public function aPageExpiresWhenARecordEmbeddedInAnEmbeddedRecordStarts(): void
    {
        // Only the location of the concert starts at self::AT.
        $this->getConnectionPool()->getConnectionForTable('tx_headlesscalendar_event')
            ->update('tx_headlesscalendar_event', ['starttime' => self::AT + 7200], ['uid' => 1903]);
        $this->warmCalendar(self::PAGE);

        $this->moveClockTo(self::AT - 60);
        self::assertSame([], $this->fetchCalendar(self::PAGE, 'HIT')['regions']['main'][0]['tx_headlesscalendar_events'][0]['location']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(['Park'], array_column($this->fetchCalendar(self::PAGE, 'MISS')['regions']['main'][0]['tx_headlesscalendar_events'][0]['location'], 'title'));
    }

    #[Test]
    public function theResourceExpiresWhenARecordItEmbedsStarts(): void
    {
        // Only the location of the concert starts at self::AT.
        $this->getConnectionPool()->getConnectionForTable('tx_headlesscalendar_event')
            ->update('tx_headlesscalendar_event', ['starttime' => self::AT + 7200], ['uid' => 1903]);
        $this->warmCalendar(self::EVENTS . '/1900');

        $this->moveClockTo(self::AT - 60);
        self::assertSame([], $this->fetchCalendar(self::EVENTS . '/1900', 'HIT')['location']);

        $this->moveClockTo(self::AT + 60);
        self::assertSame(['Park'], array_column($this->fetchCalendar(self::EVENTS . '/1900', 'MISS')['location'], 'title'));
    }

    #[Test]
    public function showingAHiddenCategoryFlushesTheResource(): void
    {
        $this->warmCalendar(self::EVENTS);
        $this->warmCalendar(self::EVENTS . '/1900');

        $this->process(['sys_category' => [1902 => ['hidden' => 0]]]);

        self::assertSame(['Music', 'Jazz'], array_column($this->fetchCalendar(self::EVENTS, 'MISS')['hydra:member'][0]['categories'], 'title'));
        self::assertSame(['Music', 'Jazz'], array_column($this->fetchCalendar(self::EVENTS . '/1900', 'MISS')['categories'], 'title'));
    }

    #[Test]
    public function theLookupOfADetailPathIsFlushedWithTheSlugOfItsRecord(): void
    {
        $lookup = 'http://calendar.localhost/_api/headless_pages?path=/event/concert';
        $this->warmCalendar($lookup);

        $this->process(['tx_headlesscalendar_event' => [1900 => ['slug' => 'open-air-concert']]]);

        self::assertSame([], $this->fetchCalendar($lookup, 'MISS')['hydra:member']);
    }

    #[Test]
    public function theLookupOfADetailPathExpiresWhenItsRecordStarts(): void
    {
        $lookup = 'http://calendar.localhost/_api/headless_pages?path=/event/festival';
        $this->warmCalendar($lookup);

        $this->moveClockTo(self::AT + 60);

        self::assertSame(1903, $this->fetchCalendar($lookup, 'MISS')['hydra:member'][0]['plugins']['headlesscalendar_eventdetail']['event']['uid']);
    }

    #[Test]
    public function renamingTheDetailPageFlushesTheRecordUrls(): void
    {
        $this->warmCalendar(self::EVENTS);
        $this->warmCalendar(self::EVENTS . '/1900');

        $this->process(['pages' => [1903 => ['slug' => '/events-detail']]]);

        self::assertSame('http://calendar.localhost/events-detail/concert', $this->fetchCalendar(self::EVENTS, 'MISS')['hydra:member'][0]['url']);
        self::assertSame('http://calendar.localhost/events-detail/concert', $this->fetchCalendar(self::EVENTS . '/1900', 'MISS')['url']);
    }

    #[Test]
    public function renamingTheTranslatedDetailPageFlushesTheTranslatedRecordUrls(): void
    {
        $germanConcert = 'http://calendar.localhost/de/_api/calendar_events/1900';
        $this->warmCalendar($germanConcert);

        $this->process(['pages' => [1913 => ['slug' => '/termin']]]);

        self::assertSame('http://calendar.localhost/de/termin/konzert', $this->fetchCalendar($germanConcert, 'MISS')['url']);
    }

    #[Test]
    public function theRecordUrlsExpireWhenTheDetailPageEnds(): void
    {
        $germanConcert = 'http://calendar.localhost/de/_api/calendar_events/1900';
        // Half an hour before anything else on the calendar starts.
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['endtime' => self::AT - 1800], ['uid' => 1903]);
        $this->warmCalendar(self::EVENTS . '/1900');
        $this->warmCalendar($germanConcert);

        $this->moveClockTo(self::AT - 1740);

        self::assertNull($this->fetchCalendar(self::EVENTS . '/1900', 'MISS')['url']);
        self::assertNull($this->fetchCalendar($germanConcert, 'MISS')['url']);
    }

    private function warmCalendar(string $url): void
    {
        self::assertSame($this->fetchCalendar($url, 'MISS'), $this->fetchCalendar($url, 'HIT'), $url);
    }

    /**
     * @param 'MISS'|'HIT' $cache
     * @return array<string, mixed>
     */
    private function fetchCalendar(string $url, string $cache): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());
        self::assertSame($cache, $response->getHeaderLine('X-TCA-API-Cache'), $url);

        return $this->json($response);
    }

    /**
     * @param array<string, array<int|string, array<string, mixed>>> $data
     */
    private function process(array $data): void
    {
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start($data, []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }
}
