<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessBootstrapHandler;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Replaces the generic pages schemas of the bootstrap resource with what its
 * handler answers, typed for the site: its navigations by name and its listed
 * settings by key, each setting typed by its current value.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-bootstrap')]
final class DescribeBootstrap
{
    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $config = $resources[HeadlessBootstrapHandler::RESOURCE] ?? null;
        $document = $event->getDocument();
        $path = $event->getContext()->prefix . '/' . HeadlessBootstrapHandler::RESOURCE;
        if ($config === null || !isset($document['paths'][$path]['get'])) {
            return;
        }

        $schemaNames = new OpenApiSchemaNames($resources);
        $prefix = $schemaNames->of($config);
        foreach (['Read', 'Write', 'Collection'] as $generic) {
            unset($document['components']['schemas'][$prefix . $generic]);
        }
        $settings = $event->getContext()->settings;
        $ref = static fn (string $name): array => ['$ref' => '#/components/schemas/' . $name];
        $object = static fn (array $properties): array => [
            'type' => 'object',
            'properties' => (object)$properties,
            'required' => array_map(strval(...), array_keys($properties)),
            'additionalProperties' => false,
        ];

        $navigation = $resources[BuildNavigationTree::RESOURCE] ?? null;
        $entry = $navigation !== null
            ? ['oneOf' => [$ref($schemaNames->of($navigation) . 'Read'), ['type' => 'null']]]
            : ['type' => 'null'];
        $navigations = [];
        foreach (array_keys(HeadlessBootstrapHandler::navigationPages($settings)) as $name) {
            $navigations[$name] = ['description' => 'The navigation from the page this name stands for, as headless_navigation shows it without a current page; null where that page is not delivered.'] + $entry;
        }
        $values = [];
        foreach (HeadlessBootstrapHandler::settingKeys($settings) as $key) {
            $values[$key] = self::typeOf($settings->get($key));
        }

        $document['components']['schemas'][$prefix . 'Read'] = $object([
            'site' => $ref($prefix . 'Site'),
            'languages' => ['type' => 'array', 'items' => $ref($prefix . 'Language'), 'description' => 'The enabled languages of the site.'],
            'navigations' => ['description' => 'The navigations of the site setting ' . HeadlessBootstrapHandler::NAVIGATIONS_SETTING . ', by name.'] + $object($navigations),
            'settings' => ['description' => 'The site settings listed in ' . HeadlessBootstrapHandler::SETTINGS_SETTING . ', by key; null when not set.'] + $object($values),
        ]);
        $document['components']['schemas'][$prefix . 'Site'] = $object([
            'identifier' => ['type' => 'string'],
            'rootPageId' => ['type' => 'integer'],
            'websiteTitle' => ['type' => ['string', 'null'], 'description' => 'Website title of the request language, else of the site; null without one.'],
            'frontendBase' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute base URL of the site on the frontend (site setting tca_api_headless.frontendBase), else the site base.'],
        ]);
        $document['components']['schemas'][$prefix . 'Language'] = $object([
            'languageId' => ['type' => 'integer'],
            'locale' => ['type' => 'string', 'description' => 'Locale of the site language, e.g. "de-DE".'],
            'hreflang' => ['type' => 'string'],
            'title' => ['type' => 'string'],
            'navigationTitle' => ['type' => 'string'],
            'base' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute base URL of the language on the frontend, with a trailing slash.'],
            'fallbacks' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Language ids the language falls back to, in order.'],
        ]);

        $operation = $document['paths'][$path]['get'];
        $headers = array_values(array_filter($operation['parameters'] ?? [], static fn (array $parameter): bool => ($parameter['in'] ?? null) === 'header'));
        unset($operation['requestBody']);
        $operation['summary'] = 'Site data for the start of a frontend';
        $operation['description'] = 'The site, its languages, its navigations and its listed settings, in the request language. The same for every visitor but for the pages the navigations show to the visitor\'s frontend groups.';
        $operation['parameters'] = $headers;
        $operation['responses'] = [
            '200' => ['description' => 'The site data', 'content' => ['application/ld+json' => ['schema' => $ref($prefix . 'Read')]]],
        ] + array_intersect_key($operation['responses'] ?? [], ['403' => true]);
        $document['paths'][$path]['get'] = $operation;

        $event->setDocument($document);
    }

    /**
     * The schema of a setting value: the type of its value.
     *
     * @return array<string, mixed>
     */
    private static function typeOf(mixed $value): array
    {
        return match (true) {
            \is_bool($value) => ['type' => 'boolean'],
            \is_int($value) => ['type' => 'integer'],
            \is_float($value) => ['type' => 'number'],
            \is_string($value) => ['type' => 'string'],
            \is_array($value) && array_is_list($value) => ['type' => 'array'],
            \is_array($value) => ['type' => 'object'],
            default => ['type' => 'null'],
        };
    }
}
