<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Form\Domain\Finishers\ConfirmationFinisher;

/**
 * Finisher "AuditConfirmation" of another extension: a ConfirmationFinisher
 * of its own that records the name instead of rendering a message.
 */
final class AuditConfirmationFinisher extends ConfirmationFinisher
{
    /** @var list<string> the names it recorded */
    public static array $names = [];

    protected function executeInternal(): string
    {
        self::$names[] = (string)$this->finisherContext->getFormValues()['name'];

        return '';
    }
}
