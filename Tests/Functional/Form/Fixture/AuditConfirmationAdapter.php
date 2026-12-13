<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use MaikSchneider\TcaApiHeadless\Form\FormFinisherAdapter;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;

/**
 * Finisher adapter of "AuditConfirmation", whose implementation extends
 * EXT:form's ConfirmationFinisher: its record is an effect, it answers no result.
 */
final class AuditConfirmationAdapter implements FormFinisherAdapter
{
    public function identifier(): string
    {
        return 'AuditConfirmation';
    }

    public function implementation(): string
    {
        return AuditConfirmationFinisher::class;
    }

    public function hasEffect(): bool
    {
        return true;
    }

    public function result(FinisherContext $finisherContext): ?array
    {
        return null;
    }

    public function resultSchema(): ?array
    {
        return null;
    }
}
