<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\Composition\PageContentReader;
use MaikSchneider\TcaApiHeadless\Processing\BodytextProcessor;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the bodytext that BodytextProcessor sends per content type: list items
 * for bullets, rows for table, an HTML string for html, Portable Text for every
 * other type.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-bodytext')]
final class DescribeBodytext
{
    private const SCHEMA_PREFIX = '#/components/schemas/';

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $content = $resources['headless_content'] ?? null;
        if ($content === null || ($content->columns['bodytext']->processor ?? null) !== BodytextProcessor::class) {
            return;
        }

        $document = $event->getDocument();
        $schemas = $document['components']['schemas'] ?? [];
        $readSchema = (new OpenApiSchemaNames($resources))->of($content) . 'Read';
        // Types the site does not deliver lose their schemas in DescribeRegions.
        $typeSchemas = array_intersect_key(
            (array)($schemas[$readSchema]['discriminator']['mapping'] ?? []),
            array_flip(PageContentReader::contentTypes($content, $event->getContext()->settings)),
        );

        $used = [];
        foreach ($typeSchemas as $cType => $reference) {
            $name = substr($reference, \strlen(self::SCHEMA_PREFIX));
            if (!isset($schemas[$name]['properties']['bodytext'])) {
                continue;
            }

            $bodytext = match ((string)$cType) {
                'bullets' => 'HeadlessBulletList',
                'table' => 'HeadlessTable',
                'html' => 'HeadlessHtml',
                default => 'PortableText',
            };
            $schemas[$name]['properties']['bodytext'] = ['$ref' => self::SCHEMA_PREFIX . $bodytext];
            $used[$bodytext] = true;
        }

        if ($used === []) {
            return;
        }

        if (isset($used['PortableText'])) {
            $schemas += self::portableTextSchemas();
        }
        if (isset($used['HeadlessHtml'])) {
            $schemas['HeadlessHtml'] = [
                'type' => 'string',
                'description' => 'HTML as entered by the editor, neither escaped nor sanitized.',
            ];
        }
        if (isset($used['HeadlessBulletList'])) {
            $schemas['HeadlessBulletList'] = [
                'description' => 'One entry per line; terms and definitions for a definition list (bullets_type 2).',
                'anyOf' => [
                    ['type' => 'array', 'items' => ['type' => 'string']],
                    [
                        'type' => 'array',
                        'items' => self::object(['term' => ['type' => 'string'], 'definition' => ['type' => 'string']]),
                    ],
                ],
            ];
        }
        if (isset($used['HeadlessTable'])) {
            $row = ['type' => 'array', 'items' => ['type' => 'string']];
            $schemas['HeadlessTable'] = self::object([
                'head' => [...$row, 'description' => 'Header row; empty without one.'],
                'body' => ['type' => 'array', 'items' => $row],
                'foot' => [...$row, 'description' => 'Footer row; empty without one.'],
            ]);
        }

        $document['components']['schemas'] = $schemas;
        $event->setDocument($document);
    }

    /**
     * @return array<string, array<string, mixed>> PortableText and the schemas it refers to
     */
    public static function portableTextSchemas(): array
    {
        $string = ['type' => 'string'];
        $inline = [
            'markDefs' => ['type' => 'array', 'items' => ['$ref' => self::SCHEMA_PREFIX . 'PortableTextLink']],
            'children' => ['type' => 'array', 'items' => ['$ref' => self::SCHEMA_PREFIX . 'PortableTextSpan']],
        ];

        return [
            'PortableText' => [
                'type' => 'array',
                'items' => ['oneOf' => [
                    ['$ref' => self::SCHEMA_PREFIX . 'PortableTextBlock'],
                    ['$ref' => self::SCHEMA_PREFIX . 'PortableTextCode'],
                    ['$ref' => self::SCHEMA_PREFIX . 'PortableTextTable'],
                ]],
                'description' => 'Rich text as Portable Text, see https://www.portabletext.org/specification/',
            ],
            'PortableTextBlock' => self::object([
                '_type' => ['type' => 'string', 'const' => 'block'],
                '_key' => $string,
                'style' => ['type' => 'string', 'enum' => ['normal', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote']],
                ...$inline,
                'listItem' => ['type' => 'string', 'enum' => ['bullet', 'number']],
                'level' => ['type' => 'integer', 'minimum' => 1],
            ], ['_type', '_key', 'style', 'markDefs', 'children']),
            'PortableTextCode' => [
                ...self::object([
                    '_type' => ['type' => 'string', 'const' => 'code'],
                    '_key' => $string,
                    'language' => [
                        'type' => 'string',
                        'description' => 'The language of the language-* class of the code element; absent without one.',
                    ],
                    'code' => [...$string, 'description' => 'The text of the code block, whitespace kept, never markup.'],
                ], ['_type', '_key', 'code']),
                'description' => 'A code block: a pre element around a single code element.',
            ],
            'PortableTextTable' => [
                ...self::object([
                    '_type' => ['type' => 'string', 'const' => 'table'],
                    '_key' => $string,
                    'caption' => ['$ref' => self::SCHEMA_PREFIX . 'PortableTextInline'],
                    'rows' => ['type' => 'array', 'items' => ['$ref' => self::SCHEMA_PREFIX . 'PortableTextTableRow']],
                ], ['_type', '_key', 'rows']),
                'description' => 'A table with its rows in document order; caption is the caption of the table or the figcaption of a figure around it, absent without one.',
            ],
            'PortableTextTableRow' => self::object([
                '_key' => $string,
                'header' => ['type' => 'boolean', 'description' => 'A header row (in thead).'],
                'cells' => ['type' => 'array', 'items' => ['$ref' => self::SCHEMA_PREFIX . 'PortableTextTableCell']],
            ]),
            'PortableTextTableCell' => self::object([
                '_key' => $string,
                'header' => ['type' => 'boolean', 'description' => 'A header cell (th), of a header row or column.'],
                'colSpan' => ['type' => 'integer', 'minimum' => 1],
                'rowSpan' => ['type' => 'integer', 'minimum' => 1],
                ...$inline,
            ]),
            'PortableTextInline' => [
                ...self::object($inline),
                'description' => 'Text with marks and links, like the children of a block; a line break separates paragraphs.',
            ],
            'PortableTextSpan' => self::object([
                '_type' => ['type' => 'string', 'const' => 'span'],
                '_key' => $string,
                'marks' => [
                    'type' => 'array',
                    'items' => $string,
                    'description' => 'Decorators (strong, em, underline, strike-through, sup, sub, code) and markDef keys.',
                ],
                'text' => $string,
            ]),
            'PortableTextLink' => self::object([
                '_type' => ['type' => 'string', 'const' => 'link'],
                '_key' => $string,
                ...DescribeLinks::PROPERTIES,
            ]),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string>|null $required all properties when null
     * @return array<string, mixed>
     */
    private static function object(array $properties, ?array $required = null): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => $required ?? array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
