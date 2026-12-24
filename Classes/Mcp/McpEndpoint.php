<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Mcp;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The MCP endpoint of a site language (Streamable HTTP, every answer one
 * JSON object), e.g. /_mcp and /de/_mcp, on sites that turn on
 * tca_api_headless.mcp.enabled.
 *
 * It runs before core's frontend and backend authentication, so session
 * cookies never reach the tools: an agent is anonymous unless it sends a key
 * as Bearer token, which is accepted over HTTPS only. The host was already
 * checked against trustedHostsPattern; browsers may call from the origins
 * the site allows.
 *
 * @internal
 */
final readonly class McpEndpoint implements MiddlewareInterface
{
    public const PATH = '_mcp';

    /** JSON-RPC requests of the tools are a few hundred bytes. */
    public const MAX_BODY_BYTES = 64 * 1024;

    public function __construct(
        private McpServer $server,
        private ResponseFactoryInterface $responseFactory,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!self::isEndpoint($request)) {
            return $handler->handle($request);
        }

        return $this->answer($request)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    private function answer(ServerRequestInterface $request): ResponseInterface
    {
        $origin = $request->getHeaderLine('Origin');
        if ($origin !== '' && !\in_array($origin, self::allowedOrigins($request), true)) {
            return $this->json(403, self::error(ProtocolError::INVALID_REQUEST, 'Origin not allowed.'));
        }
        $response = $this->respond($request);
        if ($origin === '') {
            return $response;
        }

        return $response
            ->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Vary', 'Origin');
    }

    private function respond(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'OPTIONS') {
            return $this->responseFactory->createResponse(204)
                ->withHeader('Access-Control-Allow-Methods', 'POST')
                ->withHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type, MCP-Protocol-Version, Mcp-Method, Mcp-Name')
                ->withHeader('Access-Control-Max-Age', '86400');
        }
        if ($request->getMethod() !== 'POST') {
            return $this->responseFactory->createResponse(405)->withHeader('Allow', 'POST, OPTIONS');
        }
        $normalizedParams = $request->getAttribute('normalizedParams');
        if (BearerToken::isPresent($request) && !($normalizedParams instanceof NormalizedParams && $normalizedParams->isHttps())) {
            return $this->json(403, self::error(ProtocolError::INVALID_REQUEST, 'Bearer credentials are accepted over HTTPS only.'));
        }

        $body = (string)$request->getBody();
        if (\strlen($body) > self::MAX_BODY_BYTES) {
            return $this->json(413, self::error(ProtocolError::INVALID_REQUEST, \sprintf('Requests are limited to %d bytes.', self::MAX_BODY_BYTES)));
        }
        try {
            $message = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $this->json(400, self::error(ProtocolError::PARSE_ERROR, 'Parse error'));
        }
        if (!\is_array($message) || ($message !== [] && array_is_list($message))) {
            return $this->json(400, self::error(ProtocolError::INVALID_REQUEST, 'Send one JSON-RPC message per request.'));
        }

        [$status, $answer] = $this->server->answer($message, $request);

        return $answer === null ? $this->responseFactory->createResponse($status) : $this->json($status, $answer);
    }

    private static function isEndpoint(ServerRequestInterface $request): bool
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage || !$language->isEnabled()) {
            return false;
        }
        $settings = $site->getSettings();
        if (!$settings->get('tca_api_headless.mcp.enabled', false) || !$settings->get('tca_api_headless.enabled', false) || !$settings->get('tca_api.enabled', true)) {
            return false;
        }

        return $request->getUri()->getPath() === rtrim($language->getBase()->getPath(), '/') . '/' . self::PATH;
    }

    /**
     * @return list<string>
     */
    private static function allowedOrigins(ServerRequestInterface $request): array
    {
        $site = $request->getAttribute('site');
        \assert($site instanceof Site);

        return array_values(array_filter((array)$site->getSettings()->get('tca_api_headless.mcp.allowedOrigins', []), is_string(...)));
    }

    /**
     * @return array<string, mixed>
     */
    private static function error(int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => $code, 'message' => $message]];
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(int $status, array $body): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status)->withHeader('Content-Type', 'application/json');
        $response->getBody()->write(json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return $response;
    }
}
