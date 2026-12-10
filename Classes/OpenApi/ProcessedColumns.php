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
 * schema names only its resource type, in the example of its "@type", so there
 * a column is typed when every resource of that type processes it.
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
     * @param array<string, mixed> $columnSchema
     * @return array<string, mixed>|null the schemas, null when no column of the processor is in them
     */
    public static function describe(array $resources, array $schemas, string $processor, array $columnSchema): ?array
    {
        $schemaNames = new OpenApiSchemaNames($resources);
        $described = false;
        $columnsByType = [];
        foreach ($resources as $resource) {
            $columns = array_map(\strval(...), array_keys(array_filter(
                $resource->columns,
                static fn (ColumnDefinition $column): bool => $column->processor === $processor,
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
                        $schemas[$name]['properties'][$column] = $columnSchema;
                        $described = true;
                    }
                }
            }
        }

        $embeddedColumns = array_filter(array_map(
            static fn (array $lists): array => array_values(array_intersect(...$lists)),
            $columnsByType,
        ));
        $walk = static function (array $node) use (&$walk, &$described, $embeddedColumns, $columnSchema): array {
            $type = $node['properties']['@type']['example'] ?? null;
            foreach (\is_string($type) ? $embeddedColumns[$type] ?? [] : [] as $column) {
                if (isset($node['properties'][$column])) {
                    $node['properties'][$column] = $columnSchema;
                    $described = true;
                }
            }
            foreach ($node as $key => $value) {
                if (\is_array($value)) {
                    $node[$key] = $walk($value);
                }
            }

            return $node;
        };
        if ($embeddedColumns !== []) {
            $schemas = $walk($schemas);
        }

        return $described ? $schemas : null;
    }
}
