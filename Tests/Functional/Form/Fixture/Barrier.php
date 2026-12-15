<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Core\Core\Environment;

/**
 * Holds a request at a named point until the test lets it pass, so that
 * real HTTP workers overlap where a test needs them to. A point holds only
 * when the test armed it: var/barriers/<run>.<point>.armed. Every request
 * that arrives leaves a file <run>.<point>.<id>.arrived and waits for
 * <run>.<point>.go.
 */
final class Barrier
{
    private const TIMEOUT_SECONDS = 20;

    public static function pass(mixed $run, mixed $point): void
    {
        if (!\is_string($run) || !\is_string($point) || preg_match('/^[a-z0-9-]{1,64}$/', $run . $point) !== 1) {
            return;
        }
        $prefix = Environment::getVarPath() . '/barriers/' . $run . '.' . $point;
        if (!file_exists($prefix . '.armed')) {
            return;
        }
        touch($prefix . '.' . bin2hex(random_bytes(8)) . '.arrived');
        $until = microtime(true) + self::TIMEOUT_SECONDS;
        while (!file_exists($prefix . '.go')) {
            if (microtime(true) > $until) {
                throw new \RuntimeException('Barrier ' . $run . '.' . $point . ' was never released.', 1797344601);
            }
            usleep(10000);
            clearstatcache();
        }
    }
}
