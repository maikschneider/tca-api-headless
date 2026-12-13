<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Form\Domain\Finishers\AbstractFinisher;

/**
 * Finisher "AcmeCrm" of the test forms: files a case for the city of its
 * option "city" and keeps the case reference as finisher variable.
 */
final class AcmeCrmFinisher extends AbstractFinisher
{
    protected function executeInternal(): ?string
    {
        $city = $this->parseOption('city');
        $this->finisherContext->getFinisherVariableProvider()->add($this->shortFinisherIdentifier, 'reference', 'ACME-' . strtoupper(\is_string($city) ? $city : ''));

        return null;
    }
}
