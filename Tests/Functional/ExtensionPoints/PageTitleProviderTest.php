<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * The page title provider of the fixture headless_calendar, tagged before
 * EXT:seo's: an event detail URL (page 1903 /event/{slug}, page 1904
 * /event-by-id/{uid}) is titled by its event. Events 1900 (public, German
 * 1910), 1901 (members only) and 1902 (hidden).
 */
final class PageTitleProviderTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_calendar',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Calendar/calendar.csv');
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->update('pages', ['seo_title' => 'Event details'], ['uid' => 1903]);
        $connection->update('pages', ['seo_title' => 'Event by number'], ['uid' => 1904]);
    }

    #[Test]
    public function aDetailUrlIsTitledByItsEventBeforeTheSeoTitle(): void
    {
        self::assertSame(['page' => 'Concert', 'document' => 'Concert'], $this->title('http://calendar.localhost', '/event/concert'));
        self::assertSame('Concert', $this->title('http://calendar.localhost', '/event-by-id/1900')['page']);
        self::assertSame('Konzert', $this->title('http://calendar.localhost/de', '/veranstaltung/konzert')['page']);
    }

    #[Test]
    public function thePageItselfHasNoRouteAndKeepsItsOwnTitle(): void
    {
        $page = $this->json($this->request('http://calendar.localhost/_api/headless_pages/1903'));

        self::assertSame('Event details', $page['meta']['title']['page']);
        self::assertSame('Event details', $this->title('http://calendar.localhost', '/event')['page']);
    }

    #[Test]
    public function anEventTheVisitorMayNotSeeLeavesTheTitleToThePage(): void
    {
        self::assertSame('Event by number', $this->title('http://calendar.localhost', '/event-by-id/1902')['page']);
        self::assertSame('Event details', $this->title('http://calendar.localhost', '/event/members-evening')['page']);
        self::assertSame("Members' evening", $this->title('http://calendar.localhost', '/event/members-evening', 1)['page']);
    }

    /**
     * @return array{page: string, document: string}
     */
    private function title(string $languageBase, string $path, ?int $frontendUserId = null): array
    {
        $context = new InternalRequestContext();
        if ($frontendUserId !== null) {
            $context = $context->withFrontendUserId($frontendUserId);
        }
        $response = $this->executeFrontendSubRequest(new InternalRequest($languageBase . '/_api/headless_pages?path=' . $path), $context);
        $members = $this->json($response)['hydra:member'];
        self::assertCount(1, $members, $path . ': ' . $response->getBody());

        return $members[0]['title'];
    }
}
