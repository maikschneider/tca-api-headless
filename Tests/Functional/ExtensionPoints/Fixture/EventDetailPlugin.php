<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use MaikSchneider\TcaApiHeadless\Plugin\DomainPlugin;

/**
 * The event detail: its event comes from the route, to be read from the
 * calendar_events resource.
 */
final class EventDetailPlugin implements DomainPlugin
{
    public function contentType(): string
    {
        return 'headlesscalendar_eventdetail';
    }

    public function argumentNamespace(): string
    {
        return 'tx_headlesscalendar_eventdetail';
    }

    public function arguments(): array
    {
        return [
            'controller' => ['type' => 'string', 'values' => ['Event']],
            'action' => ['type' => 'string', 'values' => ['show']],
            'event' => ['type' => 'record', 'resource' => 'calendar_events'],
        ];
    }
}
