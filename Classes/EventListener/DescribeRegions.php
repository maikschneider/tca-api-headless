<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApi\Serializer\ResourceSerializer;
use MaikSchneider\TcaApiHeadless\Composition\ContentMenus;
use MaikSchneider\TcaApiHeadless\Composition\PageContentReader;
use MaikSchneider\TcaApiHeadless\Composition\RegionMapper;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

/**
 * Types the regions that ComposePageRegions adds to a page: content of the
 * headless_content types the site delivers, and the fallback types it allows
 * as HeadlessContentFallbackRead. The records of a shortcut and the regions of
 * a b13/container element are typed the same way; the menu of a menu content
 * element by the kind of its items, see ContentMenus.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-regions')]
final class DescribeRegions
{
    private const SCHEMA_PREFIX = '#/components/schemas/';

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $pages = $resources['headless_pages'] ?? null;
        $content = $resources[PageContentReader::RESOURCE] ?? null;
        if ($pages === null || $content === null) {
            return;
        }
        $document = $event->getDocument();
        $schemaNames = new OpenApiSchemaNames($resources);
        $pageSchema = $schemaNames->of($pages) . 'Read';
        $contentSchema = $schemaNames->of($content) . 'Read';
        if (!isset($document['components']['schemas'][$pageSchema]['properties'], $document['components']['schemas'][$contentSchema])) {
            return;
        }

        $contentTypes = PageContentReader::contentTypes($content, $event->getContext()->settings);
        $document['components']['schemas'] = self::withContentTypes($document['components']['schemas'], $contentSchema, $contentTypes);
        $item = self::contentItem($document['components']['schemas'], $content, $schemaNames, $event->getContext()->settings);

        $page = &$document['components']['schemas'][$pageSchema];
        $page['properties']['regions'] = [
            'type' => 'object',
            'description' => 'Content elements by region, in their order on the page.',
            'additionalProperties' => ['type' => 'array', 'items' => $item],
        ];
        $page['required'] = array_values(array_unique([...$page['required'] ?? [], 'regions']));
        unset($page);

        $typeSchemas = (array)($document['components']['schemas'][$contentSchema]['discriminator']['mapping'] ?? []);
        $shortcutReference = (string)($typeSchemas['shortcut'] ?? '');
        $shortcutSchema = substr($shortcutReference, \strlen(self::SCHEMA_PREFIX));
        if (str_starts_with($shortcutReference, self::SCHEMA_PREFIX) && isset($document['components']['schemas'][$shortcutSchema]['properties'])) {
            $shortcut = &$document['components']['schemas'][$shortcutSchema];
            $shortcut['properties']['records'] = [
                'type' => 'array',
                'description' => 'The referenced content elements a visitor may see, in the order of the records field.',
                'items' => $item,
            ];
            $shortcut['required'] = array_values(array_unique([...$shortcut['required'] ?? [], 'records']));
            unset($shortcut);
        }

        foreach ($typeSchemas as $type => $reference) {
            $regions = RegionMapper::containerRegionsOf((string)$type);
            $schema = substr((string)$reference, \strlen(self::SCHEMA_PREFIX));
            if ($regions === null || !isset($document['components']['schemas'][$schema]['properties'])) {
                continue;
            }
            $names = array_values(array_unique($regions));
            $container = &$document['components']['schemas'][$schema];
            $container['properties']['regions'] = [
                'type' => 'object',
                'description' => 'Content elements by region of the container, in their order.',
                'properties' => (object)array_fill_keys($names, ['type' => 'array', 'items' => $item]),
                'required' => $names,
                'additionalProperties' => false,
            ];
            $container['required'] = array_values(array_unique([...$container['required'] ?? [], 'regions']));
            unset($container);
        }

        $menuPrefix = 'HeadlessMenu';
        $menuSchemas = ContentMenus::schemas($menuPrefix);
        foreach ($typeSchemas as $type => $reference) {
            $kind = ContentMenus::TYPES[(string)$type] ?? null;
            $schema = substr((string)$reference, \strlen(self::SCHEMA_PREFIX));
            if ($kind === null || !isset($document['components']['schemas'][$schema]['properties'])) {
                continue;
            }
            $kinds = [$kind];
            if ($kind === ContentMenus::SECTION_PAGES) {
                $kinds[] = ContentMenus::SECTION;
            }
            if ($kind !== ContentMenus::CONTENT) {
                $kinds[] = ContentMenus::TARGET;
            }
            foreach ($kinds as $menuKind) {
                $document['components']['schemas'][$menuPrefix . $menuKind] = $menuSchemas[$menuKind];
            }
            $menu = &$document['components']['schemas'][$schema];
            $menu['properties']['menu'] = [
                'type' => 'array',
                'description' => 'The items of the menu, in their order.',
                'items' => ['$ref' => self::SCHEMA_PREFIX . $menuPrefix . $kind],
            ];
            $menu['required'] = array_values(array_unique([...$menu['required'] ?? [], 'menu']));
            unset($menu);
        }

        $event->setDocument($document);
    }

    /**
     * The schema of one composed content element: of a content type the site
     * delivers, or of a fallback type it allows, whose schema this adds.
     * Content elements nested elsewhere, like in forms, share it.
     *
     * @param array<string, mixed> $schemas
     * @return array<string, mixed>
     */
    public static function contentItem(array &$schemas, ApiDefinition $content, OpenApiSchemaNames $schemaNames, SiteSettings $settings): array
    {
        $item = ['$ref' => self::SCHEMA_PREFIX . $schemaNames->of($content) . 'Read'];
        $fallbackTypes = PageContentReader::fallbackTypes($content, $settings);
        if ($fallbackTypes === []) {
            return $item;
        }
        $fallbackSchema = $schemaNames->of($content) . 'FallbackRead';
        $schemas[$fallbackSchema] = [
            'type' => 'object',
            'description' => 'A content type the site allows without its columns.',
            'properties' => [
                'uid' => ['type' => 'integer'],
                'CType' => ['type' => 'string', 'enum' => $fallbackTypes],
                'header' => ['type' => 'string'],
            ],
            'required' => ['uid', 'CType', 'header'],
            'additionalProperties' => false,
        ];
        // Like the content types, a fallback carries its state in a preview.
        if ($content->preview && isset($schemas['PreviewState'])) {
            $schemas[$fallbackSchema]['properties'][ResourceSerializer::PREVIEW_STATE] = ['$ref' => self::SCHEMA_PREFIX . 'PreviewState'];
        }

        return ['oneOf' => [$item, ['$ref' => self::SCHEMA_PREFIX . $fallbackSchema]]];
    }

    /**
     * Narrows the content schema to the types the site delivers and drops the
     * schemas of the other types.
     *
     * @param array<string, mixed> $schemas
     * @param list<string> $contentTypes
     * @return array<string, mixed>
     */
    private static function withContentTypes(array $schemas, string $contentSchema, array $contentTypes): array
    {
        $never = ['description' => 'The site delivers no content type with its columns.', 'not' => new \stdClass()];
        // A catalog of a single type has no discriminator: its schema is the type's schema.
        if (!isset($schemas[$contentSchema]['discriminator'])) {
            if ($contentTypes === []) {
                $schemas[$contentSchema] = $never;
            }

            return $schemas;
        }

        $mapping = (array)$schemas[$contentSchema]['discriminator']['mapping'];
        $delivered = array_intersect_key($mapping, array_flip($contentTypes));
        foreach (array_diff_key($mapping, $delivered) as $reference) {
            unset($schemas[substr((string)$reference, \strlen(self::SCHEMA_PREFIX))]);
        }

        $schemas[$contentSchema] = $delivered === [] ? $never : [
            'oneOf' => array_map(static fn (string $reference): array => ['$ref' => $reference], array_values($delivered)),
            'discriminator' => ['propertyName' => $schemas[$contentSchema]['discriminator']['propertyName'], 'mapping' => (object)$delivered],
        ];

        return $schemas;
    }
}
