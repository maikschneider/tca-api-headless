<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

/**
 * Virtual property callbacks of the fixture resource calendar_events.
 */
final class EventCallbacks
{
    /**
     * @param array<string, mixed> $serializedRow
     * @param array<string, mixed> $rawRow
     */
    public function bookingUrl(array $serializedRow, array $rawRow): string
    {
        $link = $serializedRow['bookingUrl'] ?? null;

        return \is_array($link) ? (string)($link['href'] ?? '') : '';
    }
}
