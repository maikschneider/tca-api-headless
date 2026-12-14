<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OpenApi;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;

/**
 * Types the columns of a column processor wherever their records appear in the
 * OpenAPI document: in the read schema of their resource, in the schemas of its
 * record types and where another resource embeds them. An embedded record's
 * schema names only its resource type, in the example of its "@type": where
 * only some resources of that type process a column, it may be either.
 *
 * @internal
 */
final class ProcessedColumns
{
    private const SCHEMA_PREFIX = '#/components/schemas/';

    /**
     * @param array<string, ApiDefinition> $resources
     * @param array<string, mixed> $schemas the document's components.schemas
     * @param class-string $processor
     * @param array<string, mixed>|\Closure(array<string, mixed>): array<string, mixed> $columnSchema the schema of the
     *        processed columns, or a function from the schema of a column to it
     * @return array<string, mixed>|null the schemas, null when no column of the processor is in them
     */
    public static function describe(array $resources, array $schemas, string $processor, array|\Closure $columnSchema): ?array
    {
        $schemaOf = $columnSchema instanceof \Closure ? $columnSchema : static fn (): array => $columnSchema;
        $schemaNames = new OpenApiSchemaNames($resources);
        $described = false;
        $columnsByType = [];
        foreach ($resources as $resource) {
            // A callback runs after the processor and decides the value itself.
            $columns = array_map(\strval(...), array_keys(array_filter(
                [...$resource->columns, ...$resource->virtualProperties],
                static fn (ColumnDefinition $column): bool => $column->processor === $processor && $column->callback === null,
            )));
            $columnsByType[$resource->resourceType][] = $columns;
            if ($columns === []) {
                continue;
            }

            $readSchema = $schemaNames->of($resource) . 'Read';
            $typeSchemas = array_map(
                static fn (string $reference): string => substr($reference, \strlen(self::SCHEMA_PREFIX)),
                (array)($schemas[$readSchema]['discriminator']['mapping'] ?? []),
            );
            foreach ([$readSchema, ...array_values($typeSchemas)] as $name) {
                foreach ($columns as $column) {
                    if (isset($schemas[$name]['properties'][$column])) {
                        $schemas[$name]['properties'][$column] = $schemaOf($schemas[$name]['properties'][$column]);
                        $described = true;
                    }
                }
            }
        }

        // Per resource type, the columns any of its resources process: true where all of them do.
        $embeddedColumns = [];
        foreach ($columnsByType as $type => $lists) {
            foreach (array_unique(array_merge(...$lists)) as $column) {
                $embeddedColumns[$type][$column] = array_filter($lists, static fn (array $columns): bool => !\in_array($column, $columns, true)) === [];
            }
        }
        // Embedded records are below the components' own schemas, which are typed above.
        $walk = static function (array $node, bool $embedded) use (&$walk, &$described, $embeddedColumns, $schemaOf): array {
            // A schema without properties has an empty object as properties.
            $type = \is_array($node['properties'] ?? null) ? $node['properties']['@type']['example'] ?? null : null;
            foreach ($embedded && \is_string($type) ? $embeddedColumns[$type] ?? [] : [] as $column => $processedByAll) {
                if (isset($node['properties'][$column])) {
                    $schema = $schemaOf($node['properties'][$column]);
                    $node['properties'][$column] = $processedByAll ? $schema : ['anyOf' => [$schema, $node['properties'][$column]]];
                    $described = true;
                }
            }
            foreach ($node as $key => $value) {
                if (\is_array($value)) {
                    $node[$key] = $walk($value, true);
                }
            }

            return $node;
        };
        foreach ($embeddedColumns === [] ? [] : $schemas as $name => $schema) {
            if (\is_array($schema)) {
                $schemas[$name] = $walk($schema, false);
            }
        }

        return $described ? $schemas : null;
    }
}
