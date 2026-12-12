<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

/**
 * What a field accepts as its value: a string or a list of strings, and if
 * it offers choices, only those; a date field only dates in its format. An
 * empty string or list is no choice.
 *
 * @internal
 */
final readonly class FieldShape
{
    /**
     * @param list<string>|null $choices
     * @param string|null $dateFormat the format of a date field's value
     * @param bool $sendsFormat whether the native input sends the date format along with the date
     */
    private function __construct(public bool $list, private ?array $choices, private ?string $dateFormat = null, private bool $sendsFormat = false)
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

    /**
     * A date in the PHP date format of the field; a DatePicker sends the
     * format along, as its native hidden input does.
     */
    public static function date(string $format, bool $sendsFormat): self
    {
        return new self(false, null, $format, $sendsFormat);
    }

    /**
     * Whether the value is a date that the format reads and writes back as
     * it is: no day that does not exist, no overflow into the next month.
     */
    public static function isDate(string $value, string $format): bool
    {
        // PHP throws for a NUL byte instead of failing to parse.
        if (str_contains($value, "\0")) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);

        return $date !== false && $date->format($format) === $value;
    }

    public function accepts(mixed $value): bool
    {
        if (!$this->list) {
            return \is_string($value) && ($value === '' || ($this->dateFormat === null ? $this->isChoice($value) : self::isDate($value, $this->dateFormat)));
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

    /**
     * An accepted value as the native inputs send it: the empty string for
     * no choice of a list, a DatePicker's date with its format.
     *
     * @param string|list<string> $value
     * @return string|list<string>|array{date: string, dateFormat: string}
     */
    public function argument(string|array $value): string|array
    {
        if ($this->sendsFormat && $this->dateFormat !== null && \is_string($value)) {
            return ['date' => $value, 'dateFormat' => $this->dateFormat];
        }

        return $value === [] ? '' : $value;
    }

    private function isChoice(string $value): bool
    {
        return $this->choices === null || \in_array($value, $this->choices, true);
    }
}
