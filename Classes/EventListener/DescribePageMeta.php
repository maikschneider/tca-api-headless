<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the meta object that AddPageMeta adds to a page.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-page-meta')]
final class DescribePageMeta
{
    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $pages = $resources['headless_pages'] ?? null;
        if ($pages === null) {
            return;
        }
        $document = $event->getDocument();
        $schemaNames = new OpenApiSchemaNames($resources);
        $pageSchema = $schemaNames->of($pages) . 'Read';
        if (!isset($document['components']['schemas'][$pageSchema]['properties'])) {
            return;
        }

        $string = ['type' => 'string'];
        $metaSchema = $schemaNames->of($pages) . 'Meta';
        $document['components']['schemas'][$metaSchema] = [
            'type' => 'object',
            'properties' => [
                'robots' => ['type' => 'string', 'enum' => ['index,follow', 'index,nofollow', 'noindex,follow', 'noindex,nofollow']],
                'canonical' => [
                    'description' => 'Absolute canonical URL; null when the page must not be indexed.',
                    'oneOf' => [['type' => 'string', 'format' => 'uri'], ['type' => 'null']],
                ],
                'schema' => [
                    'type' => 'object',
                    'description' => 'schema.org WebPage as JSON-LD.',
                    'properties' => [
                        '@context' => ['const' => 'https://schema.org'],
                        '@type' => ['const' => 'WebPage'],
                        'url' => ['type' => 'string', 'format' => 'uri'],
                        'name' => $string,
                        'inLanguage' => $string,
                        'description' => $string,
                    ],
                    'required' => ['@context', '@type', 'url', 'name', 'inLanguage'],
                    'additionalProperties' => false,
                ],
                'alternates' => [
                    'type' => 'array',
                    'description' => 'hreflang alternates as the frontend renders them with EXT:seo: the translated versions and x-default for the default language; none for a single one.',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'hreflang' => ['type' => 'string', 'description' => 'hreflang of a site language, or "x-default".'],
                            'href' => ['type' => 'string', 'format' => 'uri'],
                        ],
                        'required' => ['hreflang', 'href'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['robots', 'canonical', 'schema', 'alternates'],
            'additionalProperties' => false,
        ];
        $page = &$document['components']['schemas'][$pageSchema];
        $page['properties']['meta'] = ['$ref' => '#/components/schemas/' . $metaSchema];
        $page['required'] = array_values(array_unique([...$page['required'] ?? [], 'meta']));
        unset($page);
        $event->setDocument($document);
    }
}
