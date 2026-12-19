<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * A third-party extension (fixture headless_calendar) adds an own resource,
 * calendar_events, and a content type, calendar_events, that embeds its
 * records, through the public extension points only. Site "calendar" (root
 * 1900) lists the content type; events 1900 (public), 1901 (members only),
 * 1902 (hidden) and 1903 (starts in 2030) are stored on folder 1901.
 */
final class ThirdPartyResourceTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_calendar',
    ];

    private const EVENTS = 'http://calendar.localhost/_api/calendar_events';

    private const PAGE = 'http://calendar.localhost/_api/headless_pages/1900';

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Calendar/calendar.csv');
    }

    #[Test]
    public function theResourceIsServedOnSitesWithTheHeadlessSetOnly(): void
    {
        self::assertSame(200, $this->fetch(self::EVENTS)->getStatusCode());
        self::assertSame(200, $this->fetch(self::EVENTS . '/1900')->getStatusCode());
        self::assertSame(404, $this->fetch('http://other.localhost/_api/calendar_events')->getStatusCode());
        self::assertArrayNotHasKey('/_api/calendar_events', $this->openApiDocument('other')['paths'] ?? []);
    }

    #[Test]
    public function theResourceSendsTheRecordsTheVisitorMaySee(): void
    {
        self::assertSame(['Concert'], self::titles($this->json($this->fetch(self::EVENTS))['hydra:member']));
        self::assertSame(['Concert', "Members' evening"], self::titles($this->json($this->fetch(self::EVENTS, 1))['hydra:member']));
        self::assertSame(404, $this->fetch(self::EVENTS . '/1901')->getStatusCode());
        self::assertSame(200, $this->fetch(self::EVENTS . '/1901', 1)->getStatusCode());
        self::assertSame(404, $this->fetch(self::EVENTS . '/1902')->getStatusCode());
        self::assertSame(404, $this->fetch(self::EVENTS . '/1903')->getStatusCode());
    }

    #[Test]
    public function theContentTypeEmbedsTheRecordsTheVisitorMaySee(): void
    {
        self::assertSame(['Concert'], self::titles($this->embeddedEvents($this->json($this->fetch(self::PAGE)))));
        self::assertSame(['Concert', "Members' evening"], self::titles($this->embeddedEvents($this->json($this->fetch(self::PAGE, 1)))));
    }

    #[Test]
    public function theProcessorsOfTheExtensionStructureColumnsOfTheResource(): void
    {
        $concert = $this->json($this->fetch(self::EVENTS . '/1900'));

        self::assertSame(['href' => 'https://example.org/concert', 'target' => '_blank', 'title' => 'Tickets'], $concert['link']);
        self::assertSame(
            [['_key' => 'k0', '_type' => 'link', 'href' => 'http://calendar.localhost/', 'target' => null, 'title' => null]],
            $concert['description'][0]['markDefs'],
        );
        self::assertSame(['Tickets at the ', 'box office', '.'], array_column($concert['description'][0]['children'], 'text'));
        self::assertSame($concert, $this->embeddedEvents($this->json($this->fetch(self::PAGE)))[0]);
    }

    #[Test]
    public function theOpenApiDocumentTypesTheResourceAndTheContentTypeWithTheProcessedColumns(): void
    {
        $schemas = $this->openApiDocument('calendar')['components']['schemas'];
        $link = ['oneOf' => [['$ref' => '#/components/schemas/HeadlessLink'], ['type' => 'null']]];
        $portableText = ['$ref' => '#/components/schemas/PortableText'];
        $embedded = $schemas['HeadlessContentCalendarEventsRead']['properties']['tx_headlesscalendar_events']['items'];

        self::assertSame('#/components/schemas/HeadlessContentCalendarEventsRead', $schemas['HeadlessContentRead']['discriminator']['mapping']['calendar_events']);
        self::assertSame($link, $schemas['CalendarEventRead']['properties']['link']);
        self::assertSame($portableText, $schemas['CalendarEventRead']['properties']['description']);
        self::assertSame($link, $embedded['properties']['link']);
        self::assertSame($portableText, $embedded['properties']['description']);
        // A virtual property with the processor is typed too, unless a callback decides its value.
        self::assertSame($portableText, $schemas['CalendarEventRead']['properties']['summary']);
        self::assertSame($portableText, $embedded['properties']['summary']);
        self::assertNotSame($link, $schemas['CalendarEventRead']['properties']['bookingUrl']);
        self::assertNotSame($link, $embedded['properties']['bookingUrl']);
    }

    #[Test]
    public function theImagesOfTheResourceShareTheContractOfContentImages(): void
    {
        foreach (['sys_file_storage', 'sys_file', 'sys_file_metadata'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Calendar/calendar_image.csv');
        if (!is_dir($this->instancePath . '/fileadmin')) {
            mkdir($this->instancePath . '/fileadmin');
        }
        copy(__DIR__ . '/../Fixtures/Files/landscape.jpg', $this->instancePath . '/fileadmin/landscape.jpg');

        $image = $this->json($this->fetch(self::EVENTS . '/1900'))['image'];
        $document = $this->openApiDocument('calendar');

        self::assertSame(['Concert in the park', 'http://calendar.localhost/fileadmin/landscape.jpg'], [$image['metadata']['alternative'], $image['publicUrl']]);
        self::assertSame(['webp'], array_column($image['variants']['default']['sources'], 'format'));
        self::assertSame(['oneOf' => [['$ref' => '#/components/schemas/HeadlessImage'], ['type' => 'null']]], $document['components']['schemas']['CalendarEventRead']['properties']['image']);
        self::assertMatchesSchema($document, 'CalendarEventRead', $this->fetch(self::EVENTS . '/1900'));
    }

    #[Test]
    public function theCategoriesOfTheResourceShareTheContractOfPagesAndContent(): void
    {
        $concert = $this->json($this->fetch(self::EVENTS . '/1900'));
        $schemas = $this->openApiDocument('calendar')['components']['schemas'];

        self::assertSame(
            [['@type' => 'HeadlessCategory', 'uid' => 1901, 'title' => 'Music', 'parent' => ['@type' => 'HeadlessCategory', 'uid' => 1900, 'title' => 'Culture', 'parent' => null]]],
            $concert['categories'],
        );
        self::assertSame($schemas['HeadlessPagesRead']['properties']['categories'], $schemas['CalendarEventRead']['properties']['categories']);
    }

    #[Test]
    public function theResponsesMatchTheOpenApiDocument(): void
    {
        $document = $this->openApiDocument('calendar');

        self::assertMatchesSchema($document, 'CalendarEventCollection', $this->fetch(self::EVENTS, 1));
        self::assertMatchesSchema($document, 'CalendarEventRead', $this->fetch(self::EVENTS . '/1900'));
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->fetch(self::PAGE, 1));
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
     * @param array<string, mixed> $page
     * @return list<array<string, mixed>>
     */
    private function embeddedEvents(array $page): array
    {
        self::assertSame('calendar_events', $page['regions']['main'][0]['CType']);

        return $page['regions']['main'][0]['tx_headlesscalendar_events'];
    }

    /**
     * @param list<array<string, mixed>> $events
     * @return list<string>
     */
    private static function titles(array $events): array
    {
        return array_column($events, 'title');
    }
}
