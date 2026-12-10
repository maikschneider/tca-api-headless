<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\Routing\PageTargets;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the target that AddPageTarget adds to link pages and shortcuts.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-page-target')]
final class DescribePageTarget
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

        $targetSchema = $schemaNames->of($pages) . 'Target';
        $document['components']['schemas'][$targetSchema] = PageTargets::schema();
        $document['components']['schemas'][$pageSchema]['properties']['target'] = PageTargets::property($targetSchema);
        $event->setDocument($document);
    }
}
