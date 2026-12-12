<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessSearchHandler;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Replaces the generic pages schemas of the search resource with what its
 * handler answers: the closed query parameters and the results.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-search')]
final class DescribeSearch
{
    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $config = $resources[HeadlessSearchHandler::RESOURCE] ?? null;
        $document = $event->getDocument();
        $path = $event->getContext()->prefix . '/' . HeadlessSearchHandler::RESOURCE;
        if ($config === null || !isset($document['paths'][$path]['get'])) {
            return;
        }

        $prefix = (new OpenApiSchemaNames($resources))->of($config);
        foreach (['Read', 'Write', 'Collection'] as $generic) {
            unset($document['components']['schemas'][$prefix . $generic]);
        }
        $ref = static fn (string $name): array => ['$ref' => '#/components/schemas/' . $prefix . $name];
        $object = static fn (array $properties): array => [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
        $document['components']['schemas'][$prefix . 'Results'] = $object([
            'query' => ['type' => 'string', 'description' => 'The query as sent.'],
            'words' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'The search words the results contain, lower-cased, for highlighting; words excluded with "-" are not listed.'],
            'totalItems' => ['type' => 'integer', 'minimum' => 0],
            'page' => ['type' => 'integer', 'minimum' => 1],
            'itemsPerPage' => ['type' => 'integer', 'minimum' => 1, 'maximum' => HeadlessSearchHandler::MAX_ITEMS_PER_PAGE],
            'results' => ['type' => 'array', 'items' => $ref('Result')],
        ]);
        $document['components']['schemas'][$prefix . 'Result'] = $object([
            'uid' => ['type' => 'integer', 'description' => 'uid of the page in the default language.'],
            'title' => ['type' => 'string', 'description' => 'Title of the page as indexed.'],
            'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL of the indexed page in the request language, with the route arguments it was indexed with.'],
            'excerpt' => ['type' => 'string', 'description' => 'Plain text: up to 200 characters around the first search word, or the start of the indexed description, plus "…" at either end where text is left out.'],
            'section' => [
                'oneOf' => [$ref('Section'), ['type' => 'null']],
                'description' => 'The page on the first level below the site root that the result is on or below; null for the site root.',
            ],
        ]);
        $document['components']['schemas'][$prefix . 'Section'] = $object([
            'uid' => ['type' => 'integer'],
            'title' => ['type' => 'string'],
        ]);
        $document['components']['schemas'][$prefix . 'Error'] = $object([
            'error' => ['type' => 'string', 'enum' => HeadlessSearchHandler::ERRORS],
        ]);

        $json = static fn (array $schema, string $description): array => ['description' => $description, 'content' => ['application/json' => ['schema' => $schema]]];
        $integer = static fn (string $name, string $description, array $schema): array => ['name' => $name, 'in' => 'query', 'required' => false, 'description' => $description, 'schema' => ['type' => 'integer', 'minimum' => 1] + $schema];
        $operation = $document['paths'][$path]['get'];
        $headers = array_values(array_filter($operation['parameters'] ?? [], static fn (array $parameter): bool => ($parameter['in'] ?? null) === 'header'));
        unset($operation['requestBody']);
        $operation['summary'] = 'Search the pages of the site';
        $operation['description'] = 'Pages of the site in the request language from the index of EXT:indexed_search, ranked like the indexed_search plugin. Only pages the visitor may see are found. Never cached.';
        $operation['parameters'] = [
            [
                'name' => 'q',
                'in' => 'query',
                'required' => true,
                'description' => 'Search words: "quoted phrases", + (and, the default), | (or) and - (not) before a word. Only the first ' . HeadlessSearchHandler::MAX_WORDS . ' words count.',
                'schema' => ['type' => 'string', 'minLength' => 1, 'maxLength' => HeadlessSearchHandler::MAX_QUERY_LENGTH],
            ],
            $integer('page', 'Page of the results.', ['default' => 1]),
            $integer('itemsPerPage', 'Results per page.', ['default' => HeadlessSearchHandler::DEFAULT_ITEMS_PER_PAGE, 'maximum' => HeadlessSearchHandler::MAX_ITEMS_PER_PAGE]),
            $integer('section', 'uid of a page on the first level below the site root: only results on or below it.', []),
            ...$headers,
        ];
        $operation['responses'] = [
            '200' => $json($ref('Results'), 'The results'),
            '400' => $json($ref('Error'), 'A parameter is missing or out of bounds'),
            '404' => $json($ref('Error'), 'The site turns tca_api_headless.enabled off'),
        ];
        $document['paths'][$path]['get'] = $operation;

        $event->setDocument($document);
    }
}
