<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use TYPO3\CMS\Core\Utility\ArrayUtility;

/**
 * The values of a form as JSON: one object along the value paths of the
 * fields, an identifier split at its dots like EXT:form reads it. A field
 * holds a string, a date as a string in its format, or a list of strings.
 * A field left out has no value, an empty string or list clears it, and
 * null is the value of no field.
 *
 * @internal
 */
final class FormValues
{
    /** Segments of a value path at most. */
    public const MAX_DEPTH = 8;

    /** Properties and list items of a submission in total at most. */
    public const MAX_ENTRIES = 100;

    /**
     * @return non-empty-list<string>
     */
    public static function path(string $identifier): array
    {
        return explode('.', $identifier);
    }

    /**
     * Whether submitted values are an object within the depth and size limits.
     */
    public static function isBounded(mixed $values): bool
    {
        $entries = 0;

        return $values instanceof \stdClass && self::bounded($values, 1, $entries);
    }

    /**
     * The submitted values as arguments of the form runtime, if every path
     * is the path of a field and every value has the shape of its field.
     *
     * @param array<string, FieldShape> $fields the shapes of the fields by identifier
     * @return array<array-key, mixed>
     * @throws InvalidFormValues
     */
    public static function arguments(\stdClass $values, array $fields): array
    {
        $tree = [];
        foreach ($fields as $identifier => $shape) {
            $tree = ArrayUtility::setValueByPath($tree, self::path((string)$identifier), $shape);
        }
        $arguments = self::match($values, $tree);
        foreach ($fields as $identifier => $shape) {
            $leftOut = $shape->leftOut();
            if ($leftOut !== null && !ArrayUtility::isValidPath($arguments, self::path((string)$identifier))) {
                $arguments = ArrayUtility::setValueByPath($arguments, self::path((string)$identifier), $leftOut);
            }
        }

        return $arguments;
    }

    /**
     * The values with the properties of every object sorted, lists and
     * strings as they are: what makes two submissions the same.
     */
    public static function canonical(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $properties = get_object_vars($value);
            ksort($properties, SORT_STRING);

            return (object)array_map(self::canonical(...), $properties);
        }

        return \is_array($value) ? array_map(self::canonical(...), $value) : $value;
    }

    /**
     * Values by identifier as the object along their value paths.
     *
     * @param array<array-key, mixed> $values
     */
    public static function tree(array $values): \stdClass
    {
        $tree = new \stdClass();
        foreach ($values as $identifier => $value) {
            $path = self::path((string)$identifier);
            $last = array_pop($path);
            $node = $tree;
            foreach ($path as $segment) {
                $node->{$segment} ??= new \stdClass();
                $node = $node->{$segment};
            }
            $node->{$last} = $value;
        }

        return $tree;
    }

    /**
     * Counts every property and list item, at any level, and the levels of objects.
     *
     * @param \stdClass|array<array-key, mixed> $container
     */
    private static function bounded(\stdClass|array $container, int $depth, int &$entries): bool
    {
        if ($depth > self::MAX_DEPTH) {
            return false;
        }
        foreach (\is_array($container) ? $container : get_object_vars($container) as $value) {
            if (++$entries > self::MAX_ENTRIES) {
                return false;
            }
            if (($value instanceof \stdClass || \is_array($value)) && !self::bounded($value, $value instanceof \stdClass ? $depth + 1 : $depth, $entries)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $tree shapes of fields, arrays of groups
     * @return array<array-key, mixed>
     * @throws InvalidFormValues
     */
    private static function match(\stdClass $values, array $tree): array
    {
        $arguments = [];
        foreach (get_object_vars($values) as $key => $value) {
            $node = $tree[$key] ?? null;
            if ($node === null) {
                throw new InvalidFormValues(true);
            }
            if (\is_array($node)) {
                $arguments[$key] = $value instanceof \stdClass ? self::match($value, $node) : throw new InvalidFormValues(false);
                continue;
            }
            if (!$node instanceof FieldShape || !$node->accepts($value)) {
                throw new InvalidFormValues(false);
            }
            $arguments[$key] = $node->argument($value);
        }

        return $arguments;
    }
}
