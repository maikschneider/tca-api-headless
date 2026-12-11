<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\Navigation\NavigationQuery;
use MaikSchneider\TcaApiHeadless\Routing\PageTargets;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the URL, the target, the state and the subpages that BuildNavigationTree
 * adds to a navigation entry; a subpage is a navigation entry itself. Documents
 * the depth and current parameters of the show operation.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-navigation')]
final class DescribeNavigation
{
    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $navigation = $resources[BuildNavigationTree::RESOURCE] ?? null;
        if ($navigation === null) {
            return;
        }
        $document = $event->getDocument();
        $schema = (new OpenApiSchemaNames($resources))->of($navigation) . 'Read';
        if (!isset($document['components']['schemas'][$schema]['properties'])) {
            return;
        }

        $entry = $document['components']['schemas'][$schema];
        $entry['properties']['url'] = [
            'type' => ['string', 'null'],
            'format' => 'uri',
            'description' => 'Absolute URL of the page in the request language; null for a spacer (doktype 199), which is no page to link.',
        ];
        $targetSchema = (new OpenApiSchemaNames($resources))->of($navigation) . 'Target';
        $document['components']['schemas'][$targetSchema] = PageTargets::schema();
        $entry['properties']['target'] = PageTargets::property($targetSchema);
        $entry['properties']['current'] = [
            'type' => 'boolean',
            'description' => 'Whether this is the page given as "current", or a shortcut leading to it. Always false without a current page.',
        ];
        $entry['properties']['active'] = [
            'type' => 'boolean',
            'description' => 'Whether this is the current page or one of its ancestors, or a shortcut leading to one of them. Always false without a current page.',
        ];
        $entry['properties']['hasSubpages'] = [
            'type' => 'boolean',
            'description' => 'Whether the page has subpages shown in menus, whatever the depth: on the last level, children is empty although hasSubpages may be true.',
        ];
        $entry['properties']['children'] = [
            'type' => 'array',
            'description' => 'Subpages shown in menus, in their order in the page tree.',
            'items' => ['$ref' => '#/components/schemas/' . $schema],
        ];
        $entry['required'] = array_values(array_unique(array_merge($entry['required'] ?? [], ['uid', 'url', 'current', 'active', 'hasSubpages', 'children'])));
        $document['components']['schemas'][$schema] = $entry;

        $path = $event->getContext()->prefix . '/' . BuildNavigationTree::RESOURCE . '/{uid}';
        if (isset($document['paths'][$path]['get'])) {
            $operation = $document['paths'][$path]['get'];
            $operation['parameters'][] = [
                'name' => NavigationQuery::DEPTH,
                'in' => 'query',
                'required' => false,
                'description' => 'Number of page levels below the page. Defaults to the site setting tca_api_headless.navigation.depth; values above tca_api_headless.navigation.maxDepth are capped.',
                'schema' => ['type' => 'integer', 'minimum' => 1],
            ];
            $operation['parameters'][] = [
                'name' => NavigationQuery::CURRENT,
                'in' => 'query',
                'required' => false,
                'description' => 'uid of the page the visitor is on: sets "current" and "active" of the entries. A page this endpoint does not deliver (another site, not visible, not available in the request language) is ignored.',
                'schema' => ['type' => 'integer', 'minimum' => 1],
            ];
            $operation['responses']['400'] = [
                'description' => 'The depth or the current page is not a positive integer',
                'content' => ['application/ld+json' => ['schema' => ['$ref' => '#/components/schemas/HydraError']]],
            ];
            ksort($operation['responses']);
            $document['paths'][$path]['get'] = $operation;
        }

        $event->setDocument($document);
    }
}
