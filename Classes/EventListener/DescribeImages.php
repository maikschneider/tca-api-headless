<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApiHeadless\OpenApi\ProcessedColumns;
use MaikSchneider\TcaApiHeadless\Processing\ResponsiveImageProcessor;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the file columns that ResponsiveImageProcessor sends as HeadlessImage.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-images')]
final class DescribeImages
{
    private const FILE_OBJECT = '#/components/schemas/FileObject';
    private const IMAGE = '#/components/schemas/HeadlessImage';

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $document = $event->getDocument();
        $schemas = ProcessedColumns::describe(
            $event->getResources(),
            $document['components']['schemas'] ?? [],
            ResponsiveImageProcessor::class,
            self::withImages(...),
        );
        if ($schemas === null) {
            return;
        }

        $nullableString = ['type' => ['string', 'null']];
        $url = ['type' => 'string', 'format' => 'uri'];
        $width = ['type' => 'integer', 'minimum' => 0];
        $schemas['HeadlessImage'] = self::closed([
            'uid' => ['type' => 'integer'],
            'name' => ['type' => 'string'],
            'extension' => ['type' => 'string'],
            'publicUrl' => ['type' => ['string', 'null'], 'format' => 'uri', 'description' => 'Absolute URL of the original file; null for a file in a non-public storage.'],
            'mimeType' => ['type' => 'string'],
            'fileSize' => ['type' => 'integer'],
            'metadata' => self::closed([
                'title' => $nullableString,
                'alternative' => $nullableString,
                'description' => $nullableString,
                'copyright' => $nullableString,
            ]),
            'variants' => [
                'type' => 'object',
                'description' => 'Per crop variant: the image to render. Empty for a file that is not an image.',
                'additionalProperties' => ['$ref' => '#/components/schemas/HeadlessImageVariant'],
            ],
        ]);
        $schemas['HeadlessImageVariant'] = self::closed([
            'fallback' => self::closed([
                'url' => $url + ['description' => 'In the format of the original, at most as wide as the image profile allows.'],
                'width' => $width,
                'height' => $width,
            ]),
            'sources' => [
                'type' => 'array',
                'description' => 'One source per format of the image profile the graphics backend can write; none for vector images.',
                'items' => self::closed([
                    'format' => ['type' => 'string', 'enum' => ResponsiveImageProcessor::FORMATS],
                    'srcset' => [
                        'type' => 'array',
                        'items' => self::closed(['url' => $url, 'width' => $width]),
                    ],
                ]),
            ],
        ]);
        $document['components']['schemas'] = $schemas;
        $event->setDocument($document);
    }

    /**
     * A column schema with its file objects as images.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private static function withImages(array $schema): array
    {
        foreach ($schema as $key => $value) {
            if ($key === '$ref' && $value === self::FILE_OBJECT) {
                $schema[$key] = self::IMAGE;
            } elseif (\is_array($value)) {
                $schema[$key] = self::withImages($value);
            }
        }

        return $schema;
    }

    /**
     * @param array<string, mixed> $properties
     * @return array<string, mixed>
     */
    private static function closed(array $properties): array
    {
        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
