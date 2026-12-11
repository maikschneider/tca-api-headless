<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApiHeadless\OpenApi\ProcessedColumns;
use MaikSchneider\TcaApiHeadless\Processing\RouteProcessor;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the columns that RouteProcessor sends as an absolute URL or null.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-routes')]
final class DescribeRoutes
{
    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $document = $event->getDocument();
        $schemas = ProcessedColumns::describe(
            $event->getResources(),
            $document['components']['schemas'] ?? [],
            RouteProcessor::class,
            ['oneOf' => [['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL of the record\'s route.'], ['type' => 'null']]],
        );
        if ($schemas === null) {
            return;
        }

        $document['components']['schemas'] = $schemas;
        $event->setDocument($document);
    }
}
