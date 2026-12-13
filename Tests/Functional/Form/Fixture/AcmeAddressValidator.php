<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Extbase\Validation\Validator\AbstractValidator;

/**
 * Validator "AcmeAddress" of the test forms: a postal code of five digits
 * and a city, each error at its part of the address.
 */
final class AcmeAddressValidator extends AbstractValidator
{
    protected function isValid(mixed $value): void
    {
        if (!\is_array($value)) {
            $this->addError('Enter an address.', 1796059001);
            return;
        }
        if (preg_match('/^\d{5}$/', (string)($value['postalCode'] ?? '')) !== 1) {
            $this->addErrorForProperty('postalCode', 'Enter a postal code of five digits.', 1796059002);
        }
        if (trim((string)($value['city'] ?? '')) === '') {
            $this->addErrorForProperty('city', 'Enter a city.', 1796059003);
        }
    }
}
