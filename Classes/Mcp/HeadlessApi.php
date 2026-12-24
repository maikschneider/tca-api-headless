<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Mcp;

use MaikSchneider\TcaApi\Dispatcher\RequestDispatcher;
use MaikSchneider\TcaApi\Middleware\TcaApiMiddleware;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Reads a resource of the request's site language in-process: the request
 * runs through TCA API's middleware as if it had arrived over HTTP, so
 * authentication, access roles, preview, language and the response cache
 * are those of the API.
 *
 * Reads are anonymous unless they preview: only then do the request's Bearer
 * credentials go along, together with the preview header.
 *
 * @internal
 */
final readonly class HeadlessApi
{
    /** The authentication result EXT:api_key's middleware attaches; TCA API trusts it over the headers. */
    private const API_KEY_ATTRIBUTE = 'api_key';

    /** What locates the read in the site; no other attribute goes along, as any could carry an authentication result. */
    private const ATTRIBUTES = ['site', 'language', 'routing', 'normalizedParams', 'applicationType', 'frontend.cache.instruction'];

    public function __construct(
        private TcaApiMiddleware $tcaApi,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
    }

    /**
     * @param array<string, int|string|null> $query
     */
    public function read(ServerRequestInterface $request, string $resource, array $query = [], bool $preview = false): ResponseInterface
    {
        $previews = $preview && BearerToken::isPresent($request);
        // Query parameters arrive as strings over HTTP, and the handlers validate them as such.
        $query = array_map(strval(...), array_filter($query, static fn (int|string|null $value): bool => $value !== null));
        // No header of the agent's request goes along but the credentials of a preview:
        // any other one could be the credential of some authenticator.
        $headers = ['Accept' => ['application/ld+json']];
        $serverParams = array_filter(
            $request->getServerParams(),
            static fn (string $name): bool => !str_starts_with($name, 'HTTP_') && !str_starts_with($name, 'REDIRECT_HTTP_') && !str_starts_with($name, 'PHP_AUTH_') && $name !== 'AUTH_TYPE',
            ARRAY_FILTER_USE_KEY,
        );
        $attributes = self::ATTRIBUTES;
        if ($previews) {
            $headers += ['Authorization' => [BearerToken::authorization($request)], RequestDispatcher::PREVIEW_HEADER => ['1']];
            $attributes[] = self::API_KEY_ATTRIBUTE;
        }

        $apiRequest = (new ServerRequest(
            $request->getUri()->withPath($this->apiPath($request) . '/' . $resource)->withQuery(http_build_query($query, '', '&', PHP_QUERY_RFC3986)),
            'GET',
            $this->streamFactory->createStream(),
            $headers,
            $serverParams,
        ))->withQueryParams($query);
        foreach (array_intersect_key($request->getAttributes(), array_flip($attributes)) as $name => $value) {
            $apiRequest = $apiRequest->withAttribute($name, $value);
        }

        $globalRequest = $GLOBALS['TYPO3_REQUEST'] ?? null;
        try {
            return $this->tcaApi->process($apiRequest, $this->notServed());
        } finally {
            $GLOBALS['TYPO3_REQUEST'] = $globalRequest;
        }
    }

    private function apiPath(ServerRequestInterface $request): string
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        \assert($site instanceof Site && $language instanceof SiteLanguage);

        return rtrim($language->getBase()->getPath(), '/') . '/' . trim((string)$site->getSettings()->get('tca_api.apiPrefix', '_api'), '/');
    }

    private function notServed(): RequestHandlerInterface
    {
        return new class($this->responseFactory) implements RequestHandlerInterface {
            public function __construct(private readonly ResponseFactoryInterface $responseFactory)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->responseFactory->createResponse(404);
            }
        };
    }
}
