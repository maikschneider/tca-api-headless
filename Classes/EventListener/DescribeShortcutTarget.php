<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the shortcut target that AddShortcutTarget adds to shortcut pages.
 */
#[AsEventListener('tca-api-headless/describe-shortcut-target')]
final class DescribeShortcutTarget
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

        $shortcutSchema = $schemaNames->of($pages) . 'Shortcut';
        $document['components']['schemas'][$shortcutSchema] = [
            'type' => 'object',
            'properties' => [
                'uid' => ['type' => 'integer', 'description' => 'uid of the target page in the default language.'],
                'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL of the target page in the request language.'],
            ],
            'required' => ['uid', 'url'],
            'additionalProperties' => false,
        ];
        $document['components']['schemas'][$pageSchema]['properties']['shortcut'] = [
            'description' => 'Only on shortcut pages (doktype 4): the page the frontend redirects to, or null when this site does not deliver it.',
            'oneOf' => [['$ref' => '#/components/schemas/' . $shortcutSchema], ['type' => 'null']],
        ];
        $event->setDocument($document);
    }
}
