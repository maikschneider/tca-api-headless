<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApiHeadless\OpenApi\ProcessedColumns;
use MaikSchneider\TcaApiHeadless\Processing\LinkProcessor;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the link columns that LinkProcessor sends as HeadlessLink or null.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-links')]
final class DescribeLinks
{
    /**
     * Properties of a link, shared with the link annotations of Portable Text.
     */
    public const PROPERTIES = [
        'href' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute http(s), mailto or tel URL.'],
        'target' => ['type' => ['string', 'null'], 'description' => 'Link target such as "_blank"; null when not set.'],
        'title' => ['type' => ['string', 'null'], 'description' => 'Link title; null when not set.'],
    ];

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $document = $event->getDocument();
        $schemas = ProcessedColumns::describe(
            $event->getResources(),
            $document['components']['schemas'] ?? [],
            LinkProcessor::class,
            ['oneOf' => [['$ref' => '#/components/schemas/HeadlessLink'], ['type' => 'null']]],
        );
        if ($schemas === null) {
            return;
        }

        $schemas['HeadlessLink'] = self::schema();
        $document['components']['schemas'] = $schemas;
        $event->setDocument($document);
    }

    /**
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => self::PROPERTIES,
            'required' => array_keys(self::PROPERTIES),
            'additionalProperties' => false,
        ];
    }
}
