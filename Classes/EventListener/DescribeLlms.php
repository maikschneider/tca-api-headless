<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessLlmsHandler;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Replaces the generic pages schemas of the llms.txt resource with what its
 * handler answers: the llms.txt of the site as Markdown.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-llms')]
final readonly class DescribeLlms
{
    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $config = $resources[HeadlessLlmsHandler::RESOURCE] ?? null;
        $document = $event->getDocument();
        $path = $event->getContext()->prefix . '/' . HeadlessLlmsHandler::RESOURCE;
        if ($config === null || !isset($document['paths'][$path]['get'])) {
            return;
        }

        $prefix = (new OpenApiSchemaNames($resources))->of($config);
        foreach (['Read', 'Write', 'Collection'] as $generic) {
            unset($document['components']['schemas'][$prefix . $generic]);
        }

        $operation = $document['paths'][$path]['get'];
        $headers = array_values(array_filter($operation['parameters'] ?? [], static fn (array $parameter): bool => ($parameter['in'] ?? null) === 'header'));
        unset($operation['requestBody']);
        $operation['summary'] = 'llms.txt of the site';
        $operation['description'] = 'The llms.txt (llmstxt.org) of the site in the request language: the website title, the description of the root page, the pages of the pages sitemap with their descriptions, and links to the API. With full=1, every page is followed by its Markdown as headless_markdown writes it (llms-full.txt). Never cached.';
        $operation['parameters'] = [
            ['name' => 'full', 'in' => 'query', 'required' => false, 'description' => 'Every page with its Markdown; needs headless_markdown and headless_pages.', 'schema' => ['type' => 'string', 'enum' => ['1']]],
            ...$headers,
        ];
        $error = static fn (string $description): array => ['description' => $description, 'content' => ['application/ld+json' => ['schema' => ['$ref' => '#/components/schemas/HydraError']]]];
        $operation['responses'] = array_replace($operation['responses'], [
            '200' => [
                'description' => 'The llms.txt of the site',
                'content' => [DescribeMarkdown::MEDIA_TYPE => ['schema' => [
                    'type' => 'string',
                    'description' => 'The website title as heading, the description of the root page as block quote, "## Pages" with a link per page (with full=1 a heading per page and its Markdown), then "## API" with the links the request may follow (CommonMark).',
                ]]],
            ],
            '400' => $error('"full" is not "1"'),
            '403' => $error('With full=1: the request may not read headless_markdown or headless_pages'),
            '404' => $error('With full=1: the site does not serve headless_markdown or headless_pages'),
        ]);
        ksort($operation['responses']);
        $document['paths'][$path]['get'] = $operation;

        $event->setDocument($document);
    }
}
