<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;

/**
 * Counts the queries of the breadcrumb listener only: starts {@see QueryCounter}
 * right before it and stops it right after it. Registered by the
 * breadcrumb_query_counter fixture extension.
 */
final class CountBreadcrumbQueries
{
    public function start(AfterOperationEvent $event): void
    {
        QueryCounter::start();
    }

    public function stop(AfterOperationEvent $event): void
    {
        QueryCounter::stop();
    }
}
