<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Event\BeforeFileMovedEvent;

/**
 * A move that takes longer than the lease of the run: moving a file named
 * "slow-*" lets the lease of every running submission pass.
 */
final readonly class ExpireLeaseOnMove
{
    public function __construct(private ConnectionPool $connectionPool)
    {
    }

    public function __invoke(BeforeFileMovedEvent $event): void
    {
        if (str_starts_with($event->getFile()->getName(), 'slow-')) {
            $this->connectionPool->getConnectionForTable(InteractionStore::INTERACTIONS)
                ->update(InteractionStore::INTERACTIONS, ['lease_until' => 0], ['status' => 'processing']);
        }
    }
}
