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
            'media' => [
                'oneOf' => [
                    ['$ref' => '#/components/schemas/HeadlessVideo'],
                    ['$ref' => '#/components/schemas/HeadlessAudio'],
                    ['$ref' => '#/components/schemas/HeadlessExternalMedia'],
                    ['type' => 'null'],
                ],
                'description' => 'How to play a video, audio or online media file; null for any other file.',
            ],
        ]);
        $playback = [
            'autoplay' => ['type' => 'boolean'],
            'loop' => ['type' => 'boolean'],
            'muted' => ['type' => 'boolean'],
            'controls' => ['type' => 'boolean'],
        ];
        $sources = [
            'type' => 'array',
            'items' => self::closed(['url' => $url, 'mimeType' => ['type' => 'string']]),
        ];
        $schemas['HeadlessVideo'] = self::closed([
            'type' => ['type' => 'string', 'const' => 'video'],
            'sources' => $sources,
            'poster' => ['type' => ['string', 'null'], 'format' => 'uri', 'description' => 'Absolute URL of the poster image; null unless a video poster provider has one.'],
        ] + array_replace($playback, ['muted' => ['type' => 'boolean', 'description' => 'Always true for an autoplaying video.']]));
        $schemas['HeadlessAudio'] = self::closed([
            'type' => ['type' => 'string', 'const' => 'audio'],
            'sources' => $sources,
        ] + $playback);
        $schemas['HeadlessExternalMedia'] = self::closed([
            'type' => ['type' => 'string', 'const' => 'external'],
            'provider' => ['type' => 'string', 'description' => 'The file extension of the online media helper, e.g. "youtube" or "vimeo".'],
            'id' => ['type' => 'string', 'description' => 'The media id at the provider.'],
            'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'The media on the provider\'s website.'],
            'embedUrl' => ['type' => 'string', 'format' => 'uri', 'description' => 'The provider\'s player. Loading it is a request to the provider: ask for consent and allow it in the CSP first.'],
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
