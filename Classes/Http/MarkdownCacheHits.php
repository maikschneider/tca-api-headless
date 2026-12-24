<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Http;

use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessMarkdownHandler;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * TCA API answers every response cache hit as JSON-LD; a cached Markdown page
 * is answered as Markdown again.
 *
 * @internal
 */
final readonly class MarkdownCacheHits implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if ($response->getHeaderLine('X-TCA-API-Cache') !== 'HIT') {
            return $response;
        }

        $prefix = HeadlessApiPath::prefix($request);
        $markdown = $prefix . '/' . HeadlessMarkdownHandler::RESOURCE;
        $path = $request->getUri()->getPath();
        if ($prefix === null || ($path !== $markdown && !str_starts_with($path, $markdown . '/'))) {
            return $response;
        }

        return $response->withHeader('Content-Type', HeadlessMarkdownHandler::CONTENT_TYPE);
    }
}
