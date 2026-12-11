<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMapping;

/**
 * The settings of the event list a frontend needs; the internal note stays on
 * the server.
 */
final class EventListFlexForm implements FlexFormMapping
{
    public function contentType(): string
    {
        return 'headlesscalendar_events';
    }

    public function fields(): array
    {
        return [
            'itemsPerPage' => ['path' => 'settings.itemsPerPage', 'type' => 'integer'],
        ];
    }
}
