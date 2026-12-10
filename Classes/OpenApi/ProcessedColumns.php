<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OpenApi;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Configuration\ColumnDefinition;

/**
 * Types the columns of a column processor wherever their records appear in the
 * OpenAPI document: in the read schema of their resource, in the schemas of its
 * record types and where another resource embeds them. TCA API names the
 * resource type of each of these schemas in the example of their "@type".
 *
 * @internal
 */
final class ProcessedColumns
{
    /**
     * @param array<string, ApiDefinition> $resources
     * @param array<string, mixed> $schemas the document's components.schemas
     * @param class-string $processor
     * @param array<string, mixed> $columnSchema
     * @return array<string, mixed>|null the schemas, null when no column of the processor is in them
     */
    public static function describe(array $resources, array $schemas, string $processor, array $columnSchema): ?array
    {
        $columnsByType = [];
        foreach ($resources as $resource) {
            $columns = array_keys(array_filter(
                $resource->columns,
                static fn (ColumnDefinition $column): bool => $column->processor === $processor,
            ));
            if ($columns !== []) {
                $columnsByType[$resource->resourceType] = array_map(\strval(...), $columns);
            }
        }
        if ($columnsByType === []) {
            return null;
        }

        $described = false;
        $walk = static function (array $node) use (&$walk, &$described, $columnsByType, $columnSchema): array {
            $type = $node['properties']['@type']['example'] ?? null;
            foreach (\is_string($type) ? $columnsByType[$type] ?? [] : [] as $column) {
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
        $schemas = $walk($schemas);

        return $described ? $schemas : null;
    }
}
