<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessMarkdownHandler;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Replaces the generic pages schemas of the Markdown resource with what its
 * handler answers: the page as Markdown, by uid or by its mandatory path.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-markdown')]
final readonly class DescribeMarkdown
{
    public const MEDIA_TYPE = 'text/markdown';

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $config = $resources[HeadlessMarkdownHandler::RESOURCE] ?? null;
        if ($config === null) {
            return;
        }
        $document = $event->getDocument();
        $prefix = (new OpenApiSchemaNames($resources))->of($config);
        foreach (['Read', 'Write', 'Collection'] as $generic) {
            unset($document['components']['schemas'][$prefix . $generic]);
        }

        $path = $event->getContext()->prefix . '/' . HeadlessMarkdownHandler::RESOURCE;
        $error = static fn (string $description): array => ['description' => $description, 'content' => ['application/ld+json' => ['schema' => ['$ref' => '#/components/schemas/HydraError']]]];
        $markdown = [
            'description' => 'The page as Markdown',
            'content' => [self::MEDIA_TYPE => ['schema' => [
                'type' => 'string',
                'description' => 'The title as heading, the description (else the abstract) as block quote, then the content of the regions in their order (CommonMark with GFM tables).',
            ]]],
        ];
        $description = 'The page as headless_pages composes it, written as Markdown: same visibility, language availability and preview. Never cached.';
        foreach ([$path => 'list', $path . '/{uid}' => 'show'] as $operationPath => $operation) {
            if (!isset($document['paths'][$operationPath]['get'])) {
                continue;
            }
            $get = $document['paths'][$operationPath]['get'];
            $headers = array_values(array_filter($get['parameters'] ?? [], static fn (array $parameter): bool => ($parameter['in'] ?? null) === 'header'));
            $get['summary'] = $operation === 'list' ? 'A page as Markdown by its path' : 'A page as Markdown';
            $get['description'] = $operation === 'list'
                ? $description . ' The path is resolved like the page lookup; a path without a page, or with a redirect, answers 404.'
                : $description;
            $get['parameters'] = $operation === 'list' ? [[
                'name' => 'path',
                'in' => 'query',
                'required' => true,
                'description' => 'Page path below the base of the request language, e.g. "/about".',
                'schema' => ['type' => 'string', 'minLength' => 1],
            ], ...$headers] : $headers;
            unset($get['requestBody'], $get['responses']['400']);
            $get['responses'] = array_replace(
                $get['responses'],
                ['200' => $markdown, '404' => $error('The page is not found or not served in the request language')],
                $operation === 'list' ? ['400' => $error('The path is missing')] : [],
            );
            ksort($get['responses']);
            $document['paths'][$operationPath]['get'] = $get;
        }

        $event->setDocument($document);
    }
}
