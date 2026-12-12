<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

/**
 * What a field accepts as its value: a string or a list of strings, and if
 * it offers choices, only those. An empty string or list is no choice.
 *
 * @internal
 */
final readonly class FieldShape
{
    /**
     * @param list<string>|null $choices
     */
    private function __construct(public bool $list, private ?array $choices)
    {
    }

    /**
     * @param list<string>|null $choices
     */
    public static function string(?array $choices = null): self
    {
        return new self(false, $choices);
    }

    /**
     * @param list<string>|null $choices
     */
    public static function list(?array $choices = null): self
    {
        return new self(true, $choices);
    }

    public function accepts(mixed $value): bool
    {
        if (!$this->list) {
            return \is_string($value) && ($value === '' || $this->isChoice($value));
        }
        if (!\is_array($value) || !array_is_list($value)) {
            return false;
        }
        foreach ($value as $item) {
            if (!\is_string($item) || !$this->isChoice($item)) {
                return false;
            }
        }

        // Each choice once, like the native inputs send them.
        return \count(array_unique($value, SORT_STRING)) === \count($value);
    }

    private function isChoice(string $value): bool
    {
        return $this->choices === null || \in_array($value, $this->choices, true);
    }
}
