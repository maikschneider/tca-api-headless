<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\ModifyOpenApiDocumentEvent;
use MaikSchneider\TcaApi\OpenApi\OpenApiSchemaNames;
use MaikSchneider\TcaApiHeadless\Composition\ErrorPage;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessPageHandler;
use TYPO3\CMS\Core\Attribute\AsEventListener;

/**
 * Types the error page HeadlessPageHandler adds to a page not found: to the
 * 404 of the show and to the empty collection of the path lookup.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/describe-error-page')]
final class DescribeErrorPage
{
    private const SCHEMA_PREFIX = '#/components/schemas/';

    public function __invoke(ModifyOpenApiDocumentEvent $event): void
    {
        $resources = $event->getResources();
        $pages = $resources[HeadlessPageHandler::LOOKUP_RESOURCE] ?? null;
        if ($pages === null) {
            return;
        }
        $document = $event->getDocument();
        $schemaName = (new OpenApiSchemaNames($resources))->of($pages);
        if (!isset($document['components']['schemas'][$schemaName . 'Read'])) {
            return;
        }

        $errorPage = [
            '$ref' => self::SCHEMA_PREFIX . $schemaName . 'Read',
            'description' => 'The page the site configures for a 404 in its errorHandling (handler "Page"), in the request language, as its show answers it. Absent when none is configured, or it is of another site, not visible or not served in the request language.',
        ];
        $notFoundSchema = $schemaName . 'NotFound';
        $document['components']['schemas'][$notFoundSchema] = [
            'allOf' => [['$ref' => self::SCHEMA_PREFIX . 'HydraError']],
            'type' => 'object',
            'properties' => [ErrorPage::PROPERTY => $errorPage],
        ];
        if (isset($document['components']['schemas'][$schemaName . 'Collection']['properties'])) {
            $document['components']['schemas'][$schemaName . 'Collection']['properties'][ErrorPage::PROPERTY] = $errorPage;
        }

        $path = $event->getContext()->prefix . '/' . HeadlessPageHandler::LOOKUP_RESOURCE . '/{uid}';
        if (isset($document['paths'][$path]['get']['responses']['404'])) {
            $document['paths'][$path]['get']['responses']['404'] = [
                'description' => 'The page is not found, with the error page of the site',
                'content' => ['application/ld+json' => ['schema' => ['$ref' => self::SCHEMA_PREFIX . $notFoundSchema]]],
            ];
        }

        $event->setDocument($document);
    }
}
