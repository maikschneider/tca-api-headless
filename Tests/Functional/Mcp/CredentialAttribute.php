<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Mcp;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Attaches a credential to the request like EXT:api_key's middleware does,
 * for the header X-Test-Credential. BearerCredentialAuthenticator rejects it,
 * so any read it reaches answers 401.
 */
final readonly class CredentialAttribute implements MiddlewareInterface
{
    public const NAME = 'test.credential';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getHeaderLine('X-Test-Credential') === BearerCredentialAuthenticator::TOKEN) {
            $request = $request->withAttribute(self::NAME, true);
        }

        return $handler->handle($request);
    }
}
