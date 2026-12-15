<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Extbase\Validation\Validator\AbstractValidator;

/**
 * Validator "Barrier" of the test forms: holds a submission at the point
 * "submit" of the run its value names, after it was bound and before it
 * claims the interaction. Never adds an error.
 */
final class BarrierValidator extends AbstractValidator
{
    protected function isValid(mixed $value): void
    {
        Barrier::pass($value, 'submit');
    }
}
