<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use MaikSchneider\TcaApiHeadless\Form\FormFinisherAdapter;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;

/**
 * Finisher adapter of "AcmeCrm": a case filed is an effect, its reference
 * the result; the reference of the city "Fail" makes the adapter throw.
 */
final class AcmeCrmAdapter implements FormFinisherAdapter
{
    public function identifier(): string
    {
        return 'AcmeCrm';
    }

    public function implementation(): string
    {
        return AcmeCrmFinisher::class;
    }

    public function hasEffect(): bool
    {
        return true;
    }

    public function result(FinisherContext $finisherContext): array
    {
        $reference = (string)$finisherContext->getFinisherVariableProvider()->get('AcmeCrm', 'reference');
        if ($reference === 'ACME-FAIL') {
            throw new \RuntimeException('The case has no reference.', 1796059004);
        }

        return ['reference' => $reference];
    }

    public function resultSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['reference' => ['type' => 'string', 'description' => 'The reference of the case filed.']],
            'required' => ['reference'],
            'additionalProperties' => false,
        ];
    }
}
