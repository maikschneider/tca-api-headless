<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the language versions that AddLanguageVersions adds to a page.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-language-versions')]
final class DescribeLanguageVersions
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

        $languageSchema = $schemaNames->of($pages) . 'Language';
        $document['components']['schemas'][$languageSchema] = [
            'type' => 'object',
            'properties' => [
                'languageId' => ['type' => 'integer'],
                'locale' => ['type' => 'string', 'description' => 'Locale of the site language, e.g. "de-DE".'],
                'hreflang' => ['type' => 'string'],
                'title' => ['type' => 'string', 'description' => 'Title of the site language.'],
                'url' => [
                    'description' => 'Absolute URL of the page in this language; null when it is not available.',
                    'oneOf' => [['type' => 'string', 'format' => 'uri'], ['type' => 'null']],
                ],
                'available' => ['type' => 'boolean', 'description' => 'Whether the frontend serves the page in this language, translated or as a fallback.'],
                'active' => ['type' => 'boolean', 'description' => 'Whether this is the request language.'],
            ],
            'required' => ['languageId', 'locale', 'hreflang', 'title', 'url', 'available', 'active'],
            'additionalProperties' => false,
        ];
        $page = &$document['components']['schemas'][$pageSchema];
        $page['properties']['languages'] = [
            'type' => 'array',
            'description' => 'The page in every language of the site, for a language switcher.',
            'items' => ['$ref' => '#/components/schemas/' . $languageSchema],
        ];
        $page['required'] = array_values(array_unique([...$page['required'] ?? [], 'languages']));
        unset($page);
        $event->setDocument($document);
    }
}
