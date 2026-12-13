<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use MaikSchneider\TcaApiHeadless\Sitemap\RecordSitemap;

/**
 * The events of the calendar_events resource with the URLs of their detail page.
 */
final class EventSitemap implements RecordSitemap
{
    public function key(): string
    {
        return 'events';
    }

    public function resource(): string
    {
        return 'calendar_events';
    }

    public function urlProperty(): string
    {
        return 'url';
    }
}
