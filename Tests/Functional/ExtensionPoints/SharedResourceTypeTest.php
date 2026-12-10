<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Two resources of one resource type (fixtures headless_calendar and
 * headless_calendar_feed): only calendar_events processes link and
 * description, so only its schema types them as processed.
 */
final class SharedResourceTypeTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_calendar',
        __DIR__ . '/../Fixtures/Extensions/headless_calendar_feed',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Calendar/calendar.csv');
    }

    #[Test]
    public function onlyTheResourceWithTheProcessorTypesItsColumnsAsProcessed(): void
    {
        $document = $this->openApiDocument('calendar');
        $schemas = $document['components']['schemas'];

        self::assertSame(['$ref' => '#/components/schemas/PortableText'], $schemas['CalendarEventRead']['properties']['description']);
        self::assertSame(['oneOf' => [['type' => 'string'], ['type' => 'null']]], $schemas['CalendarEventCalendarFeedRead']['properties']['description']);
        self::assertSame(['oneOf' => [['type' => 'string'], ['type' => 'null']]], $schemas['CalendarEventCalendarFeedRead']['properties']['link']);
        self::assertMatchesSchema($document, 'CalendarEventCalendarFeedCollection', $this->request('http://calendar.localhost/_api/calendar_feed'));
        self::assertMatchesSchema($document, 'CalendarEventRead', $this->request('http://calendar.localhost/_api/calendar_events/1900'));
    }
}
