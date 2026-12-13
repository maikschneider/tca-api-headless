<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use MaikSchneider\TcaApiHeadless\Form\FormElementAdapter;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * Element adapter of the compound element "AcmeAddress" of the test forms:
 * street, postal code, city and one of the countries the element offers.
 */
final class AcmeAddressAdapter implements FormElementAdapter
{
    private const PARTS = ['street', 'postalCode', 'city', 'country'];

    public function type(): string
    {
        return 'AcmeAddress';
    }

    public function describe(FormElementInterface $element, FormRuntime $runtime): array
    {
        return ['countries' => array_values(array_map(strval(...), (array)($element->getProperties()['countries'] ?? [])))];
    }

    public function schema(): array
    {
        return ['countries' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The countries to choose from, as ISO 3166-1 alpha-2 codes.']];
    }

    public function valueSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => array_fill_keys(self::PARTS, ['type' => 'string']),
            'required' => self::PARTS,
            'additionalProperties' => false,
        ];
    }

    public function value(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return null;
        }
        $address = [];
        foreach (self::PARTS as $part) {
            $address[$part] = \is_string($value[$part] ?? null) ? $value[$part] : '';
        }

        return $address;
    }

    public function argument(mixed $value, array $element): mixed
    {
        $parts = $value instanceof \stdClass ? get_object_vars($value) : [];
        $keys = array_keys($parts);
        sort($keys);
        $expected = self::PARTS;
        sort($expected);
        if ($keys !== $expected || array_filter($parts, \is_string(...)) !== $parts) {
            return null;
        }
        if ($parts['country'] !== '' && !\in_array($parts['country'], (array)($element['countries'] ?? []), true)) {
            return null;
        }

        return array_merge(array_flip(self::PARTS), $parts);
    }
}
