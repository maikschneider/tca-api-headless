<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use MaikSchneider\TcaApiHeadless\Plugin\DomainPlugin;

/**
 * The event list: its page of results comes from the route.
 */
final class EventListPlugin implements DomainPlugin
{
    public function contentType(): string
    {
        return 'headlesscalendar_events';
    }

    public function argumentNamespace(): string
    {
        return 'tx_headlesscalendar_events';
    }

    public function arguments(): array
    {
        return [
            'action' => ['type' => 'string', 'values' => ['list']],
            'currentPage' => ['type' => 'integer'],
        ];
    }
}
