<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessSitemapHandler;
use MaikSchneider\TcaApiHeadless\Sitemap\SitemapReader;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Replaces the generic pages schemas of the sitemap resource with what its
 * handler answers: the sitemap index or one page of a sitemap, in JSON or XML.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-sitemap')]
final readonly class DescribeSitemap
{
    // The values of the TCA field pages.sitemap_changefreq.
    private const CHANGE_FREQUENCIES = ['always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never'];

    public function __construct(
        private SitemapReader $sitemapReader,
    ) {
    }

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $config = $resources[HeadlessSitemapHandler::RESOURCE] ?? null;
        $document = $event->getDocument();
        $path = $event->getContext()->prefix . '/' . HeadlessSitemapHandler::RESOURCE;
        if ($config === null || !isset($document['paths'][$path]['get'])) {
            return;
        }

        $prefix = (new OpenApiSchemaNames($resources))->of($config);
        foreach (['Read', 'Write', 'Collection'] as $generic) {
            unset($document['components']['schemas'][$prefix . $generic]);
        }
        $keys = $this->sitemapReader->keys($event->getContext());
        $ref = static fn (string $name): array => ['$ref' => '#/components/schemas/' . $prefix . $name];
        $object = static fn (array $properties): array => [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
        $sitemap = ['type' => 'string', 'enum' => $keys, 'description' => 'Name of the sitemap: "pages" or a record sitemap.'];
        $page = ['type' => 'integer', 'minimum' => 1];
        $date = ['type' => ['string', 'null'], 'format' => 'date-time', 'description' => 'Last modification (ISO 8601); null when unknown.'];
        $document['components']['schemas'][$prefix . 'Read'] = ['oneOf' => [$ref('Index'), $ref('Urls')]];
        $document['components']['schemas'][$prefix . 'Index'] = $object([
            'sitemaps' => ['type' => 'array', 'items' => $ref('IndexEntry'), 'description' => 'Every page of every sitemap with URLs.'],
        ]);
        $document['components']['schemas'][$prefix . 'IndexEntry'] = $object([
            'sitemap' => $sitemap,
            'page' => $page,
            'lastModified' => ['description' => 'Last modification of any URL of the sitemap (ISO 8601); null when unknown.'] + $date,
        ]);
        $document['components']['schemas'][$prefix . 'Urls'] = $object([
            'sitemap' => $sitemap,
            'page' => $page,
            'totalPages' => $page,
            'urls' => ['type' => 'array', 'items' => $ref('Url')],
        ]);
        $document['components']['schemas'][$prefix . 'Url'] = $object([
            'loc' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL on the frontend base.'],
            'lastModified' => $date,
            'changefreq' => ['type' => ['string', 'null'], 'enum' => [...self::CHANGE_FREQUENCIES, null], 'description' => 'Change frequency of a page; null when unset and for records.'],
            'priority' => ['type' => 'number', 'minimum' => 0, 'maximum' => 1, 'description' => 'Priority of a page; 0.5 for records.'],
        ]);

        $operation = $document['paths'][$path]['get'];
        $headers = array_values(array_filter($operation['parameters'] ?? [], static fn (array $parameter): bool => ($parameter['in'] ?? null) === 'header'));
        unset($operation['requestBody']);
        $operation['summary'] = 'Sitemaps of the site';
        $operation['description'] = 'The sitemap index, or with "sitemap" one page of the URLs of a sitemap, in the request language: the pages the frontend serves (EXT:seo\'s site settings seo.sitemap.pages.*) and the records of the record sitemaps. With format=xml as sitemap XML (sitemaps.org), whose index links to "' . HeadlessSitemapHandler::FRONTEND_PATH . '" with the same query below the language base on the frontend; XML is never cached.';
        $operation['parameters'] = [
            ['name' => 'sitemap', 'in' => 'query', 'required' => false, 'description' => 'A sitemap; without it, the index.', 'schema' => $sitemap],
            ['name' => 'page', 'in' => 'query', 'required' => false, 'description' => 'Page of the sitemap; only with "sitemap".', 'schema' => $page + ['default' => 1]],
            ['name' => 'format', 'in' => 'query', 'required' => false, 'description' => 'Sitemap XML instead of JSON.', 'schema' => ['type' => 'string', 'enum' => ['xml']]],
            ...$headers,
        ];
        $error = static fn (string $description): array => ['description' => $description, 'content' => ['application/ld+json' => ['schema' => ['$ref' => '#/components/schemas/HydraError']]]];
        $operation['responses'] = [
            '200' => [
                'description' => 'The index or the page of the sitemap',
                'content' => [
                    'application/ld+json' => ['schema' => $ref('Read')],
                    'application/xml' => ['schema' => ['type' => 'string', 'description' => 'A sitemapindex or urlset document.']],
                ],
            ],
            '400' => $error('A parameter is invalid'),
            '404' => $error('The site has no such sitemap or page of it'),
        ];
        $document['paths'][$path]['get'] = $operation;

        $event->setDocument($document);
    }
}
