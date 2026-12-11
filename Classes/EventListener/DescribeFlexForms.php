<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\Composition\PageContentReader;
use MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMappings;
use MaikSchneider\TcaApiHeadless\Processing\FlexFormProcessor;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the FlexForm values that FlexFormProcessor sends per content type: an
 * object of the mapped fields, or null for a content type without a mapping.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-flexforms')]
final readonly class DescribeFlexForms
{
    private const SCHEMA_PREFIX = '#/components/schemas/';

    public function __construct(
        private FlexFormMappings $mappings,
    ) {
    }

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $content = $resources[PageContentReader::RESOURCE] ?? null;
        $column = $content?->columns['pi_flexform'] ?? null;
        // A callback runs after the processor and decides the value itself.
        if ($content === null || $column?->processor !== FlexFormProcessor::class || $column->callback !== null) {
            return;
        }

        $document = $event->getDocument();
        $schemas = $document['components']['schemas'] ?? [];
        $readSchema = (new OpenApiSchemaNames($resources))->of($content) . 'Read';
        $typeSchemas = array_intersect_key(
            (array)($schemas[$readSchema]['discriminator']['mapping'] ?? []),
            array_flip(PageContentReader::contentTypes($content, $event->getContext()->settings)),
        );

        $described = false;
        foreach ($typeSchemas as $cType => $reference) {
            $name = substr($reference, \strlen(self::SCHEMA_PREFIX));
            if (!isset($schemas[$name]['properties']['pi_flexform'])) {
                continue;
            }
            $fields = $this->mappings->fields((string)$cType);
            $schemas[$name]['properties']['pi_flexform'] = $fields === null
                ? ['type' => 'null', 'description' => 'No FlexForm values are mapped for this content type.']
                : ['oneOf' => [self::values($fields), ['type' => 'null']], 'description' => 'The mapped FlexForm values; null when the stored FlexForm does not match the mapping.'];
            $described = true;
            foreach ($fields ?? [] as $field) {
                if ($field['type'] === 'richText') {
                    $schemas += DescribeBodytext::portableTextSchemas();
                }
                if ($field['type'] === 'link') {
                    $schemas['HeadlessLink'] ??= DescribeLinks::schema();
                }
            }
        }

        if ($described) {
            $document['components']['schemas'] = $schemas;
            $event->setDocument($document);
        }
    }

    /**
     * @param array<string, array{type: string, values: list<string|int>|null}> $fields
     * @return array<string, mixed>
     */
    private static function values(array $fields): array
    {
        $properties = [];
        foreach ($fields as $name => $field) {
            $properties[$name] = match ($field['type']) {
                'link' => ['oneOf' => [['$ref' => self::SCHEMA_PREFIX . 'HeadlessLink'], ['type' => 'null']]],
                'richText' => ['$ref' => self::SCHEMA_PREFIX . 'PortableText'],
                'files' => ['type' => 'array', 'items' => ['$ref' => self::SCHEMA_PREFIX . 'FileObject']],
                default => ['type' => [$field['type'], 'null']] + ($field['values'] === null ? [] : ['enum' => [...$field['values'], null]]),
            };
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
