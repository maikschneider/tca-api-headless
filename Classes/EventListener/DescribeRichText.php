<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApiHeadless\OpenApi\ProcessedColumns;
use MaikSchneider\TcaApiHeadless\Processing\RichTextProcessor;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the rich text columns that RichTextProcessor sends as PortableText.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-rich-text')]
final class DescribeRichText
{
    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $document = $event->getDocument();
        $schemas = ProcessedColumns::describe(
            $event->getResources(),
            $document['components']['schemas'] ?? [],
            RichTextProcessor::class,
            ['$ref' => '#/components/schemas/PortableText'],
        );
        if ($schemas === null) {
            return;
        }

        $document['components']['schemas'] = $schemas + DescribeBodytext::portableTextSchemas();
        $event->setDocument($document);
    }
}
