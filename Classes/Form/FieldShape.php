<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

/**
 * What a field accepts as its value: a string or a list of strings, and if
 * it offers choices, only those; a date field only dates in its format, an
 * AdvancedPassword a password with its confirmation. An empty string or list
 * is no choice.
 *
 * @internal
 */
final readonly class FieldShape
{
    /**
     * @param list<string>|null $choices
     * @param string|null $dateFormat the format of a date field's value
     * @param bool $sendsFormat whether the native input sends the date format along with the date
     * @param bool $confirmed whether the value is a password with its confirmation
     */
    private function __construct(public bool $list, private ?array $choices, private ?string $dateFormat = null, private bool $sendsFormat = false, private bool $confirmed = false)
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
     * A password and its confirmation, as the two native inputs of an
     * AdvancedPassword send them: {"password": "…", "confirmation": "…"}.
     */
    public static function confirmedPassword(): self
    {
        return new self(false, null, confirmed: true);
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
        if ($this->confirmed) {
            $parts = $value instanceof \stdClass ? get_object_vars($value) : [];

            return \count($parts) === 2 && \is_string($parts['password'] ?? null) && \is_string($parts['confirmation'] ?? null);
        }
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
     * no choice of a list, a DatePicker's date with its format, a password
     * with its confirmation.
     *
     * @param string|list<string>|\stdClass $value
     * @return string|list<string>|array{date: string, dateFormat: string}|array{password: mixed, confirmation: mixed}
     */
    public function argument(string|array|\stdClass $value): string|array
    {
        if ($value instanceof \stdClass) {
            return ['password' => $value->password, 'confirmation' => $value->confirmation];
        }
        if ($this->sendsFormat && $this->dateFormat !== null && \is_string($value)) {
            return ['date' => $value, 'dateFormat' => $this->dateFormat];
        }

        return $value === [] ? '' : $value;
    }

    /**
     * The value EXT:form gets for a field left out: none, except for an
     * AdvancedPassword, whose two native inputs always send a value.
     *
     * @return array{password: '', confirmation: ''}|null
     */
    public function leftOut(): ?array
    {
        return $this->confirmed ? ['password' => '', 'confirmation' => ''] : null;
    }

    private function isChoice(string $value): bool
    {
        return $this->choices === null || \in_array($value, $this->choices, true);
    }
}
