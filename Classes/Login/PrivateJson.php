<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Login;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * JSON responses of the login resources: they belong to one visitor, so no
 * cache may keep them.
 *
 * @internal
 */
final readonly class PrivateJson
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
    ) {
    }

    /**
     * @param array<string, mixed> $body
     */
    public function response(int $status, array $body): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($status)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'private, no-store');
        $response->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $response;
    }

    public function error(int $status, string $code): ResponseInterface
    {
        return $this->response($status, ['error' => $code]);
    }
}
