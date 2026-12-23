<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\Plugin\DomainPlugin;
use MaikSchneider\TcaApiHeadless\Plugin\DomainPlugins;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture\EventDetailPlugin;
use MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture\EventListPlugin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Two Extbase plugins of the fixture headless_calendar, placed on site
 * "calendar" and never executed: the event list on page 1902 (/calendar, route
 * /page-{page}) and the event detail on page 1903 (/event, route /{slug} with
 * a PersistedAliasMapper) and on page 1904 (/event-by-id, route /{uid} without
 * an aspect). Events 1900 (public), 1901 (members only), 1902 (hidden) and 1903
 * (starts in 2030).
 */
final class DomainPluginTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_calendar',
    ];

    private const LOOKUP = 'http://calendar.localhost/_api/headless_pages?path=';

    /** An hour before event 1903 starts (2030-01-01) */
    private const NOW = 1893456000 - 3600;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Calendar/calendar.csv');
        $this->moveClockTo(self::NOW);
    }

    #[Test]
    public function aDetailPathSendsTheEventToFetchFromItsResource(): void
    {
        $member = $this->member('/event/concert');

        self::assertSame([
            '@type' => 'HeadlessPages',
            '@id' => '/_api/headless_pages/1903',
            'uid' => 1903,
            'title' => ['page' => 'Concert', 'document' => 'Concert'],
            'plugins' => [
                'headlesscalendar_eventdetail' => [
                    'controller' => 'Event',
                    'action' => 'show',
                    'event' => ['@type' => 'CalendarEvent', '@id' => '/_api/calendar_events/1900', 'uid' => 1900],
                ],
            ],
        ], $member);
        self::assertSame('Concert', $this->json($this->fetch('http://calendar.localhost' . $member['plugins']['headlesscalendar_eventdetail']['event']['@id']))['title']);
    }

    #[Test]
    public function aDetailPathHasNoMarkdownOfItsPage(): void
    {
        self::assertSame(404, $this->request('http://calendar.localhost/_api/headless_markdown?path=/event/concert')->getStatusCode());
        self::assertSame(200, $this->request('http://calendar.localhost/_api/headless_markdown/1903')->getStatusCode());
    }

    #[Test]
    public function onlyTheArgumentsAndValuesAPluginAllowsAreSent(): void
    {
        $plugins = $this->domainPlugins(new EventListPlugin(), new EventDetailPlugin(), new class() implements DomainPlugin {
            public function contentType(): string
            {
                return 'text';
            }

            public function argumentNamespace(): string
            {
                return 'tx_archive';
            }

            public function arguments(): array
            {
                return ['year' => ['type' => 'integer', 'values' => [2030]], 'q' => ['type' => 'string']];
            }
        });

        self::assertSame(
            ['headlesscalendar_events' => ['currentPage' => 3]],
            $plugins->routeArguments(['tx_headlesscalendar_events' => ['action' => 'archive', 'currentPage' => 3, 'controller' => 'Event', 'filter' => ['year' => '2030']]], '/_api'),
        );
        self::assertSame([], $plugins->routeArguments(['tx_headlesscalendar_events' => ['action' => ['list']], 'tx_archive' => ['year' => '2031'], 'action' => 'list'], '/_api'));
        self::assertSame(['text' => ['year' => 2030]], $plugins->routeArguments(['tx_archive' => ['year' => '2030', 'q' => ['jazz']]], '/_api'));
        self::assertSame(['text' => ['q' => 'jazz']], $plugins->routeArguments(['tx_archive' => ['q' => 'jazz']], '/_api'));
        self::assertSame(
            ['headlesscalendar_eventdetail' => ['action' => 'show', 'event' => ['@type' => 'CalendarEvent', '@id' => '/api/calendar_events/1903', 'uid' => 1903]]],
            $plugins->routeArguments(['tx_headlesscalendar_eventdetail' => ['action' => 'show', 'controller' => 'Other', 'event' => 1903]], '/api'),
        );
    }

    #[Test]
    public function aListPathSendsItsPageOfResults(): void
    {
        // The list plugin doesn't allow the controller the route sets as well.
        self::assertSame(['headlesscalendar_events' => ['action' => 'list', 'currentPage' => 2]], $this->member('/calendar/page-2')['plugins']);
        self::assertArrayNotHasKey('plugins', $this->member('/calendar'));
        // An action the list plugin doesn't allow.
        self::assertArrayNotHasKey('plugins', $this->member('/calendar/archive'));
    }

    #[Test]
    public function theRouteResolvesRecordsLikeTheFrontendAndTheResourceDecidesOnAccess(): void
    {
        self::assertSame([], $this->members('/event/rehearsal'));
        self::assertSame([], $this->members('/event/festival'));
        // Core's route aspects resolve records of any user group, before the user is known.
        $event = $this->member('/event/members-evening')['plugins']['headlesscalendar_eventdetail']['event'];
        self::assertSame(1901, $event['uid']);
        self::assertSame(404, $this->fetch('http://calendar.localhost' . $event['@id'])->getStatusCode());
        self::assertSame(200, $this->fetch('http://calendar.localhost' . $event['@id'], 1)->getStatusCode());
    }

    #[Test]
    public function aRecordOfARouteWithoutAspectIsCheckedByItsResource(): void
    {
        $event = $this->member('/event-by-id/1902')['plugins']['headlesscalendar_eventdetail']['event'];

        self::assertSame(['@type' => 'CalendarEvent', '@id' => '/_api/calendar_events/1902', 'uid' => 1902], $event);
        self::assertSame(404, $this->fetch('http://calendar.localhost' . $event['@id'])->getStatusCode());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function valuesNotAllowed(): array
    {
        return [
            'not a number' => ['/event-by-id/concert'],
            'leading zero' => ['/event-by-id/01900'],
            'plus sign' => ['/event-by-id/+1900'],
            'negative' => ['/event-by-id/-1900'],
            'zero' => ['/event-by-id/0'],
            'too large' => ['/event-by-id/99999999999999999999'],
        ];
    }

    #[Test]
    #[DataProvider('valuesNotAllowed')]
    public function anArgumentWithAValueTheArgumentDoesNotAllowIsLeftOut(string $path): void
    {
        self::assertSame(['headlesscalendar_eventdetail' => ['controller' => 'Event', 'action' => 'show']], $this->member($path)['plugins']);
    }

    #[Test]
    public function thePlacementsSendOnlyTheColumnsAndSettingsOfTheCatalog(): void
    {
        $list = $this->json($this->fetch('http://calendar.localhost/_api/headless_pages/1902'))['regions']['main'][0];
        $detail = $this->json($this->fetch('http://calendar.localhost/_api/headless_pages/1903'))['regions']['main'][0];

        self::assertSame('headlesscalendar_events', $list['CType']);
        self::assertSame(['itemsPerPage' => 10], $list['pi_flexform']);
        self::assertSame('headlesscalendar_eventdetail', $detail['CType']);
        foreach (['pages', 'recursive', 'list_type'] as $column) {
            self::assertArrayNotHasKey($column, $list);
            self::assertArrayNotHasKey($column, $detail);
        }
    }

    #[Test]
    public function theOpenApiDocumentTypesTheArgumentsOfEachPlugin(): void
    {
        $document = $this->openApiDocument('calendar');
        $plugins = $document['components']['schemas']['HeadlessPagesLookup']['properties']['plugins'];

        self::assertFalse($plugins['additionalProperties']);
        self::assertSame(['action', 'currentPage'], array_keys($plugins['properties']['headlesscalendar_events']['properties']));
        self::assertSame(['type' => 'string', 'enum' => ['list']], $plugins['properties']['headlesscalendar_events']['properties']['action']);
        self::assertSame(['type' => 'integer'], $plugins['properties']['headlesscalendar_events']['properties']['currentPage']);
        self::assertSame('CalendarEvent', $plugins['properties']['headlesscalendar_eventdetail']['properties']['event']['properties']['@type']['const']);
        foreach (['/event/concert', '/calendar/page-2', '/calendar', '/event/rehearsal'] as $path) {
            self::assertMatchesSchema($document, 'HeadlessPagesCollection', $this->fetch(self::LOOKUP . $path));
        }
    }

    #[Test]
    public function aSiteWithoutPluginsHasNoPluginArguments(): void
    {
        self::assertArrayNotHasKey('plugins', $this->json($this->fetch('http://localhost/_api/headless_pages?path=/'))['hydra:member'][0]);
        self::assertArrayHasKey('plugins', $this->openApiDocument('main')['components']['schemas']['HeadlessPagesLookup']['properties']);
    }

    /**
     * @return array<string, array{DomainPlugin, string}>
     */
    public static function misconfiguredPlugins(): array
    {
        $plugin = static fn (string $contentType, string $namespace, array $arguments): DomainPlugin => new class($contentType, $namespace, $arguments) implements DomainPlugin {
            /**
             * @param array<array-key, array<string, mixed>> $arguments
             */
            public function __construct(private string $contentType, private string $namespace, private array $arguments)
            {
            }

            public function contentType(): string
            {
                return $this->contentType;
            }

            public function argumentNamespace(): string
            {
                return $this->namespace;
            }

            public function arguments(): array
            {
                return $this->arguments;
            }
        };
        $page = ['page' => ['type' => 'integer']];

        return [
            'unknown content type' => [$plugin('unknown_plugin', 'tx_unknown', $page), 'tt_content has no content type "unknown_plugin".'],
            'plugin of the list type' => [$plugin('legacy_plugin', 'tx_legacy', $page), '"legacy_plugin" is a plugin of the content type "list" (list_type)'],
            'invalid namespace' => [$plugin('text', 'tx-text', $page), 'the argument namespace must start with a letter'],
            'no arguments' => [$plugin('text', 'tx_text', []), 'it allows no argument.'],
            'invalid argument name' => [$plugin('text', 'tx_text', ['page-number' => ['type' => 'integer']]), 'argument "page-number": the name must start with a letter'],
            'list of arguments' => [$plugin('text', 'tx_text', [['type' => 'integer']]), 'argument "0": the name must start with a letter'],
            'unknown option' => [$plugin('text', 'tx_text', ['page' => ['type' => 'integer', 'path' => 'x']]), 'argument "page": unknown option(s) "path".'],
            'unknown type' => [$plugin('text', 'tx_text', ['page' => ['type' => 'number']]), 'argument "page": type must be one of string, integer, record.'],
            'values of another type' => [$plugin('text', 'tx_text', ['page' => ['type' => 'integer', 'values' => ['1']]]), 'argument "page": values must be a non-empty list'],
            'empty values' => [$plugin('text', 'tx_text', ['action' => ['type' => 'string', 'values' => []]]), 'argument "action": values must be a non-empty list'],
            'values of a record' => [$plugin('text', 'tx_text', ['event' => ['type' => 'record', 'resource' => 'calendar_events', 'values' => [1]]]), 'argument "event": values must be a non-empty list'],
            'resource of a string' => [$plugin('text', 'tx_text', ['action' => ['type' => 'string', 'resource' => 'calendar_events']]), 'argument "action": only a record has a resource.'],
            'record without resource' => [$plugin('text', 'tx_text', ['event' => ['type' => 'record']]), 'argument "event": a record needs a TCA API resource with a show endpoint, "" is none.'],
            'record of an unknown resource' => [$plugin('text', 'tx_text', ['event' => ['type' => 'record', 'resource' => 'news']]), '"news" is none.'],
            'record of a resource without show' => [$plugin('text', 'tx_text', ['item' => ['type' => 'record', 'resource' => 'headless_content']]), '"headless_content" is none.'],
        ];
    }

    #[Test]
    #[DataProvider('misconfiguredPlugins')]
    public function aMisconfiguredPluginIsRejected(DomainPlugin $plugin, string $message): void
    {
        // TYPO3 13 lists the plugins of the content type "list" here; TYPO3 14 has no such column.
        $GLOBALS['TCA']['tt_content']['columns']['list_type']['config']['items'][] = ['label' => 'Legacy', 'value' => 'legacy_plugin'];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->domainPlugins($plugin)->all();
    }

    #[Test]
    public function aContentTypeOrNamespaceIsDescribedByOnePluginOnly(): void
    {
        $describe = static fn (string $contentType, string $namespace): DomainPlugin => new class($contentType, $namespace) implements DomainPlugin {
            public function __construct(private readonly string $contentType, private readonly string $namespace)
            {
            }

            public function contentType(): string
            {
                return $this->contentType;
            }

            public function argumentNamespace(): string
            {
                return $this->namespace;
            }

            public function arguments(): array
            {
                return ['page' => ['type' => 'integer']];
            }
        };

        try {
            $this->domainPlugins($describe('text', 'tx_a'), $describe('text', 'tx_b'))->all();
            self::fail('A content type described twice was accepted.');
        } catch (\InvalidArgumentException $exception) {
            self::assertStringContainsString('content type "text" is described by another plugin as well.', $exception->getMessage());
        }
        $this->expectExceptionMessage('the argument namespace "tx_a" is used by the plugin of content type "text" as well.');
        $this->domainPlugins($describe('text', 'tx_a'), $describe('header', 'tx_a'))->all();
    }

    private function domainPlugins(DomainPlugin ...$plugins): DomainPlugins
    {
        return new DomainPlugins($plugins, $this->get(ApiRegistry::class), $this->get(CacheDependencies::class));
    }

    /**
     * @return array<string, mixed>
     */
    private function member(string $path, ?int $frontendUserId = null): array
    {
        $members = $this->members($path, $frontendUserId);
        self::assertCount(1, $members, $path);

        return $members[0];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function members(string $path, ?int $frontendUserId = null): array
    {
        return $this->json($this->fetch(self::LOOKUP . $path, $frontendUserId))['hydra:member'];
    }

    private function fetch(string $url, ?int $frontendUserId = null): ResponseInterface
    {
        $context = new InternalRequestContext();
        if ($frontendUserId !== null) {
            $context = $context->withFrontendUserId($frontendUserId);
        }

        return $this->executeFrontendSubRequest(new InternalRequest($url), $context);
    }
}
