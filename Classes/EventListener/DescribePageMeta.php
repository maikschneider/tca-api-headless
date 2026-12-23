<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\PageTitle\PageTitle;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the meta object that AddPageMeta adds to a page, and the page title
 * shared with the path lookup.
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
        $titleSchema = $schemaNames->of($pages) . 'Title';
        $document['components']['schemas'][$titleSchema] = PageTitle::schema();
        $metaSchema = $schemaNames->of($pages) . 'Meta';
        $document['components']['schemas'][$metaSchema] = [
            'type' => 'object',
            'properties' => [
                'title' => ['$ref' => '#/components/schemas/' . $titleSchema],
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
                        'isPartOf' => [
                            'type' => 'object',
                            'description' => 'The website in the request language.',
                            'properties' => [
                                '@type' => ['const' => 'WebSite'],
                                'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Base of the request language.'],
                                'name' => ['type' => 'string', 'description' => 'Website title of the site language, else of the site; left out without one.'],
                                'inLanguage' => $string,
                            ],
                            'required' => ['@type', 'url', 'inLanguage'],
                            'additionalProperties' => false,
                        ],
                        'breadcrumb' => [
                            'type' => 'object',
                            'description' => 'The breadcrumbs of the page, from the site root down to the page.',
                            'properties' => [
                                '@type' => ['const' => 'BreadcrumbList'],
                                'itemListElement' => [
                                    'type' => 'array',
                                    'minItems' => 1,
                                    'items' => [
                                        'type' => 'object',
                                        'properties' => [
                                            '@type' => ['const' => 'ListItem'],
                                            'position' => ['type' => 'integer', 'minimum' => 1],
                                            'name' => ['type' => 'string', 'description' => 'nav_title of the breadcrumb, else its title.'],
                                            'item' => ['type' => 'string', 'format' => 'uri'],
                                        ],
                                        'required' => ['@type', 'position', 'name', 'item'],
                                        'additionalProperties' => false,
                                    ],
                                ],
                            ],
                            'required' => ['@type', 'itemListElement'],
                            'additionalProperties' => false,
                        ],
                    ],
                    'required' => ['@context', '@type', 'url', 'name', 'inLanguage', 'isPartOf', 'breadcrumb'],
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
                'twitter' => [
                    'type' => 'object',
                    'description' => 'The Twitter card tags as EXT:seo renders them; null or empty for a tag it does not render.',
                    'properties' => [
                        'card' => [
                            'description' => 'twitter_card (core: "summary" or "summary_large_image"); without it "summary" once the page renders any Open Graph or Twitter tag.',
                            'oneOf' => [$string, ['type' => 'null']],
                        ],
                        'title' => ['description' => 'twitter_title', 'oneOf' => [$string, ['type' => 'null']]],
                        'description' => ['description' => 'twitter_description', 'oneOf' => [$string, ['type' => 'null']]],
                        'images' => [
                            'type' => 'array',
                            'description' => 'twitter_image, processed like og_image.',
                            'items' => [
                                'type' => 'object',
                                'properties' => [
                                    'url' => ['type' => 'string', 'format' => 'uri'],
                                    'alt' => ['oneOf' => [$string, ['type' => 'null']]],
                                ],
                                'required' => ['url', 'alt'],
                                'additionalProperties' => false,
                            ],
                        ],
                    ],
                    'required' => ['card', 'title', 'description', 'images'],
                    'additionalProperties' => false,
                ],
            ],
            'required' => ['title', 'robots', 'canonical', 'schema', 'alternates', 'twitter'],
            'additionalProperties' => false,
        ];
        $page = &$document['components']['schemas'][$pageSchema];
        $page['properties']['meta'] = ['$ref' => '#/components/schemas/' . $metaSchema];
        $page['required'] = array_values(array_unique([...$page['required'] ?? [], 'meta']));
        unset($page);
        $event->setDocument($document);
    }
}
