<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Mcp;

/**
 * Checks tool arguments against the input schemas of SiteTools, which use
 * only what is checked here: an object of string and integer properties,
 * with required properties, no others, and per property its bounds or values.
 *
 * @internal
 */
final class ToolArguments
{
    /**
     * @param array<string, mixed> $schema
     * @return array<string, int|string>
     * @throws ToolCallFailed
     */
    public static function validate(array $schema, mixed $arguments): array
    {
        $arguments ??= [];
        if (!\is_array($arguments) || ($arguments !== [] && array_is_list($arguments))) {
            throw new ToolCallFailed('The arguments must be an object.');
        }
        /** @var array<string, array<string, mixed>> $properties */
        $properties = $schema['properties'];
        foreach ((array)($schema['required'] ?? []) as $name) {
            if (!\array_key_exists($name, $arguments)) {
                throw new ToolCallFailed(\sprintf('"%s" is required.', $name));
            }
        }

        $valid = [];
        foreach ($arguments as $name => $value) {
            $property = $properties[$name] ?? null;
            if ($property === null) {
                throw new ToolCallFailed(\sprintf('Unknown argument "%s".', $name));
            }
            $valid[$name] = self::value((string)$name, $property, $value);
        }

        return $valid;
    }

    /**
     * @param array<string, mixed> $property
     */
    private static function value(string $name, array $property, mixed $value): int|string
    {
        if ($property['type'] === 'integer') {
            if (!\is_int($value) || $value < ($property['minimum'] ?? PHP_INT_MIN) || $value > ($property['maximum'] ?? PHP_INT_MAX)) {
                throw new ToolCallFailed(\sprintf('"%s" must be an integer from %d to %d.', $name, $property['minimum'] ?? PHP_INT_MIN, $property['maximum'] ?? PHP_INT_MAX));
            }

            return $value;
        }

        $length = \is_string($value) ? mb_strlen($value) : -1;
        if ($length < ($property['minLength'] ?? 0) || $length > ($property['maxLength'] ?? PHP_INT_MAX)) {
            throw new ToolCallFailed(\sprintf('"%s" must be a string of %d to %d characters.', $name, $property['minLength'] ?? 0, $property['maxLength'] ?? PHP_INT_MAX));
        }
        if (isset($property['enum']) && !\in_array($value, $property['enum'], true)) {
            throw new ToolCallFailed(\sprintf('"%s" must be one of: %s.', $name, implode(', ', $property['enum'])));
        }

        return (string)$value;
    }
}
