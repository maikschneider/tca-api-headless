<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content\Fixture;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;

/**
 * Types the output of TagListProcessor in every content type schema that has
 * the column, like a project types the output of its own processors.
 */
final class DescribeTagList
{
    private const SCHEMA_PREFIX = '#/components/schemas/';

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $content = $resources['headless_content'] ?? null;
        if ($content === null) {
            return;
        }

        $document = $event->getDocument();
        $readSchema = (new OpenApiSchemaNames($resources))->of($content) . 'Read';
        foreach ((array)($document['components']['schemas'][$readSchema]['discriminator']['mapping'] ?? []) as $reference) {
            $name = substr((string)$reference, \strlen(self::SCHEMA_PREFIX));
            if (isset($document['components']['schemas'][$name]['properties']['tx_contentcatalog_tags'])) {
                $document['components']['schemas'][$name]['properties']['tx_contentcatalog_tags'] = ['type' => 'array', 'items' => ['type' => 'string']];
            }
        }
        $event->setDocument($document);
    }
}
