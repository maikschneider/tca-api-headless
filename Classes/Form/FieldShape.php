<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

/**
 * What a field accepts as its value: a string or a list of strings, and if
 * it offers choices, only those; a date field only dates in its format, an
 * AdvancedPassword a password with its confirmation, an upload field a list
 * of files, a field of an element adapter what its adapter accepts. An empty
 * string or list is no choice.
 *
 * @internal
 */
final readonly class FieldShape
{
    /**
     * @param list<string>|null $choices for an upload field, the upload ids of the files it holds
     * @param string|null $dateFormat the format of a date field's value
     * @param bool $sendsFormat whether the native input sends the date format along with the date
     * @param bool $confirmed whether the value is a password with its confirmation
     * @param bool $upload whether the value is a list of files
     * @param bool $multiple whether an upload field takes several files
     * @param bool $removable whether a file an upload field holds may be removed
     * @param FormElementAdapter|null $adapter the adapter of the field's element type
     * @param array<string, mixed> $element the element as the page showed it, for its adapter
     */
    private function __construct(
        public bool $list,
        private ?array $choices,
        private ?string $dateFormat = null,
        private bool $sendsFormat = false,
        private bool $confirmed = false,
        public bool $upload = false,
        public bool $multiple = false,
        private bool $removable = false,
        private ?FormElementAdapter $adapter = null,
        private array $element = [],
    ) {
    }

    /**
     * A field of an element adapter: its adapter judges the value.
     *
     * @param array<string, mixed> $element the element as the page showed it
     */
    public static function adapted(FormElementAdapter $adapter, array $element): self
    {
        return new self(false, null, adapter: $adapter, element: $element);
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
     * The files of a FileUpload or ImageUpload: a list of a file it holds,
     * {"id": "…"}, or a new one, {"part": "…"} with the name of its part of
     * the multipart request. A field takes one file unless it is multiple.
     * Unless its files are removable, it keeps every file it holds; a new
     * file replaces that of a field of one file.
     *
     * @param list<string> $held the upload ids of the files it holds
     */
    public static function upload(array $held, bool $multiple, bool $removable): self
    {
        return new self(true, $held, upload: true, multiple: $multiple, removable: $removable);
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

    /**
     * A submitted value as the argument EXT:form maps; that of an adapted
     * field converted once, by its adapter.
     *
     * @throws InvalidFormValues if the field doesn't accept it
     */
    public function map(mixed $value): mixed
    {
        $argument = match (true) {
            $this->adapter !== null => $this->adapter->argument($value, $this->element),
            $this->accepts($value) => $this->argument($value),
            default => null,
        };

        return $argument ?? throw new InvalidFormValues(false);
    }

    public function accepts(mixed $value): bool
    {
        if ($this->adapter !== null) {
            return $this->adapter->argument($value, $this->element) !== null;
        }
        if ($this->confirmed) {
            $parts = $value instanceof \stdClass ? get_object_vars($value) : [];

            return \count($parts) === 2 && \is_string($parts['password'] ?? null) && \is_string($parts['confirmation'] ?? null);
        }
        if ($this->upload) {
            return $this->acceptsFiles($value);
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
     * with its confirmation; the files of an upload field as arrays.
     *
     * @param string|list<string|\stdClass>|\stdClass $value
     * @return string|list<string>|list<array{id: string}|array{part: string}>|array{date: string, dateFormat: string}|array{password: mixed, confirmation: mixed}
     */
    public function argument(string|array|\stdClass $value): string|array
    {
        if ($this->upload && \is_array($value)) {
            return array_map(static fn (mixed $file): array => (array)$file, $value);
        }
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
     * AdvancedPassword, whose two native inputs always send a value, and an
     * upload field, which keeps its files like the hidden inputs of the
     * native one do.
     *
     * @return array{password: '', confirmation: ''}|list<array{id: string}>|null
     */
    public function leftOut(): ?array
    {
        if ($this->upload) {
            return $this->choices === [] ? null : array_map(static fn (string $id): array => ['id' => $id], $this->choices ?? []);
        }

        return $this->confirmed ? ['password' => '', 'confirmation' => ''] : null;
    }

    private function isChoice(string $value): bool
    {
        return $this->choices === null || \in_array($value, $this->choices, true);
    }

    private function acceptsFiles(mixed $value): bool
    {
        if (!\is_array($value) || !array_is_list($value) || (!$this->multiple && \count($value) > 1)) {
            return false;
        }
        $kept = [];
        $parts = [];
        foreach ($value as $file) {
            $properties = $file instanceof \stdClass ? get_object_vars($file) : [];
            if (\count($properties) !== 1) {
                return false;
            }
            if (\is_string($properties['id'] ?? null) && $this->isChoice($properties['id'])) {
                $kept[] = $properties['id'];
            } elseif (\is_string($properties['part'] ?? null) && $properties['part'] !== '') {
                $parts[] = $properties['part'];
            } else {
                return false;
            }
        }
        if (\count(array_unique($kept)) !== \count($kept) || \count(array_unique($parts)) !== \count($parts)) {
            return false;
        }

        // Without removal, only a new file of a field of one file replaces the one it holds.
        return $this->removable || array_diff($this->choices ?? [], $kept) === [] || (!$this->multiple && $parts !== []);
    }
}
