<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApi\Serializer\ResourceSerializer;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessPageHandler;
use MaikSchneider\TcaApiHeadless\PageTitle\PageTitle;
use MaikSchneider\TcaApiHeadless\Plugin\DomainPlugins;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Types the page collection as what HeadlessPageHandler makes of it: the lookup
 * of one page by its mandatory path, answered with at most one page reference
 * (with the route arguments its domain plugins allow), or with the redirect for
 * the path when EXT:redirects is installed.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-path-lookup')]
final readonly class DescribePathLookup
{
    private const SCHEMA_PREFIX = '#/components/schemas/';

    public function __construct(
        private DomainPlugins $domainPlugins,
        private ApiRegistry $apiRegistry,
    ) {
    }

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $pages = $resources[HeadlessPageHandler::LOOKUP_RESOURCE] ?? null;
        if ($pages === null) {
            return;
        }
        $document = $event->getDocument();
        $schemaName = (new OpenApiSchemaNames($resources))->of($pages);
        $collectionSchema = $schemaName . 'Collection';
        if (!isset($document['components']['schemas'][$collectionSchema]['properties']['hydra:member'])) {
            return;
        }

        $lookupSchema = $schemaName . 'Lookup';
        $titleSchema = $schemaName . 'Title';
        $document['components']['schemas'][$titleSchema] = PageTitle::schema();
        $document['components']['schemas'][$lookupSchema] = [
            'type' => 'object',
            'description' => 'The page found at the path; fetch the page itself by its uid.',
            'properties' => [
                '@type' => ['type' => 'string'],
                '@id' => ['type' => 'string'],
                'uid' => ['type' => 'integer', 'description' => 'uid of the page in the default language.'],
                HeadlessPageHandler::TITLE => ['$ref' => self::SCHEMA_PREFIX . $titleSchema],
            ],
            'required' => ['@type', '@id', 'uid', HeadlessPageHandler::TITLE],
            'additionalProperties' => false,
        ];
        // In a preview, the page found carries its previewState like the page itself.
        $previewState = $document['components']['schemas'][$schemaName . 'Read']['properties'][ResourceSerializer::PREVIEW_STATE] ?? null;
        if ($previewState !== null) {
            $document['components']['schemas'][$lookupSchema]['properties'][ResourceSerializer::PREVIEW_STATE] = $previewState;
        }
        $plugins = $this->domainPlugins->all();
        if ($plugins !== []) {
            $document['components']['schemas'][$lookupSchema]['properties'][HeadlessPageHandler::PLUGINS] = $this->pluginsSchema($plugins);
        }
        $document['components']['schemas'][$collectionSchema]['properties']['hydra:member'] = [
            'type' => 'array',
            'maxItems' => 1,
            'items' => ['$ref' => self::SCHEMA_PREFIX . $lookupSchema],
        ];
        $description = 'Resolves the path like the frontend in the request language. An unknown path answers an empty collection, with the error page of the site when it configures one.';
        if (ExtensionManagementUtility::isLoaded('redirects')) {
            $redirectSchema = $schemaName . 'Redirect';
            $document['components']['schemas'][$redirectSchema] = [
                'type' => 'object',
                'description' => 'The redirect of EXT:redirects for the path.',
                'properties' => [
                    'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL of the redirect target.'],
                    'statusCode' => ['type' => 'integer', 'description' => 'HTTP status code of the redirect, e.g. 301.'],
                ],
                'required' => ['url', 'statusCode'],
                'additionalProperties' => false,
            ];
            $document['components']['schemas'][$collectionSchema]['properties']['redirect'] = ['$ref' => self::SCHEMA_PREFIX . $redirectSchema];
            $description .= ' A redirect of EXT:redirects for the path comes first: the collection is then empty and carries the redirect.';
        }

        $path = $event->getContext()->prefix . '/' . HeadlessPageHandler::LOOKUP_RESOURCE;
        if (isset($document['paths'][$path]['get'])) {
            $operation = $document['paths'][$path]['get'];
            $operation['summary'] = 'Look up a page by its path';
            $operation['description'] = $description;
            // The lookup has no pages to paginate or fields to select; headers such as the preview header stay.
            $headers = array_values(array_filter($operation['parameters'] ?? [], static fn (array $parameter): bool => ($parameter['in'] ?? null) === 'header'));
            $operation['parameters'] = [[
                'name' => 'path',
                'in' => 'query',
                'required' => true,
                'description' => 'Page path below the base of the request language, e.g. "/about".',
                'schema' => ['type' => 'string', 'minLength' => 1],
            ], ...$headers];
            if (isset($operation['responses']['400'])) {
                $operation['responses']['400']['description'] = 'The path is missing';
            }
            $document['paths'][$path]['get'] = $operation;
        }

        $event->setDocument($document);
    }

    /**
     * @param array<string, array{namespace: string, arguments: array<string, array{type: string, values: list<string|int>|null, resource: string|null}>}> $plugins
     * @return array<string, mixed>
     */
    private function pluginsSchema(array $plugins): array
    {
        $properties = [];
        foreach ($plugins as $contentType => $plugin) {
            $arguments = [];
            foreach ($plugin['arguments'] as $name => $argument) {
                $arguments[$name] = match ($argument['type']) {
                    'record' => $this->recordSchema((string)$argument['resource']),
                    default => array_filter([
                        'type' => $argument['type'],
                        'enum' => $argument['values'],
                    ], static fn (mixed $value): bool => $value !== null),
                };
            }
            $properties[$contentType] = [
                'type' => 'object',
                'description' => \sprintf('The arguments of the route in namespace "%s" that the plugin allows.', $plugin['namespace']),
                'properties' => $arguments,
                'additionalProperties' => false,
            ];
        }

        return [
            'type' => 'object',
            'description' => 'The route arguments of the path by plugin content type (CType), only those each plugin allows; left out without any.',
            'properties' => $properties,
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recordSchema(string $resourceName): array
    {
        $resource = $this->apiRegistry->get($resourceName);

        return [
            'type' => 'object',
            'description' => 'The record to fetch from its resource, which decides whether the visitor may see it.',
            'properties' => [
                '@type' => ['type' => 'string', 'const' => $resource?->resourceType],
                '@id' => ['type' => 'string'],
                'uid' => ['type' => 'integer'],
            ],
            'required' => ['@type', '@id', 'uid'],
            'additionalProperties' => false,
        ];
    }
}
