<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use MaikSchneider\TcaApiHeadless\Form\FormFinisherAdapter;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;

/**
 * Finisher adapter of "Probe": no effect, no result; it fails to read the
 * result of a probe in mode "resultException".
 */
final class ProbeFinisherAdapter implements FormFinisherAdapter
{
    public function identifier(): string
    {
        return 'Probe';
    }

    public function implementation(): string
    {
        return ProbeFinisher::class;
    }

    public function hasEffect(): bool
    {
        return false;
    }

    public function result(FinisherContext $finisherContext): ?array
    {
        if ($finisherContext->getFinisherVariableProvider()->exists('Probe', 'failResult')) {
            throw new \RuntimeException('The probe has no result.', 1796059005);
        }

        return null;
    }

    public function resultSchema(): ?array
    {
        return null;
    }
}
