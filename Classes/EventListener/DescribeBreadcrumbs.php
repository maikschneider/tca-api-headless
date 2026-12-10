<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the breadcrumb trail that AddBreadcrumbs adds to a page.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-breadcrumbs')]
final class DescribeBreadcrumbs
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

        $breadcrumbSchema = $schemaNames->of($pages) . 'Breadcrumb';
        $document['components']['schemas'][$breadcrumbSchema] = [
            'type' => 'object',
            'properties' => [
                'uid' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'nav_title' => ['type' => 'string', 'description' => 'Navigation title; empty when the page has none.'],
                'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL of the page in the request language.'],
                'doktype' => ['type' => 'integer'],
            ],
            'required' => ['uid', 'title', 'nav_title', 'url', 'doktype'],
            'additionalProperties' => false,
        ];
        $page = &$document['components']['schemas'][$pageSchema];
        $page['properties']['breadcrumbs'] = [
            'type' => 'array',
            'description' => 'The pages from the site root down to this page that the frontend shows to the visitor, including pages hidden in menus.',
            'items' => ['$ref' => '#/components/schemas/' . $breadcrumbSchema],
        ];
        $page['required'] = array_values(array_unique([...$page['required'] ?? [], 'breadcrumbs']));
        unset($page);
        $event->setDocument($document);
    }
}
