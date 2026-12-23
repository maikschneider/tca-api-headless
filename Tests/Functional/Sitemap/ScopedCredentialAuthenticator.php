<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Sitemap;

use MaikSchneider\TcaApi\Security\Authentication\AuthenticationResult;
use MaikSchneider\TcaApi\Security\Authentication\Principal;
use MaikSchneider\TcaApi\Security\Authentication\RequestHeaderAuthenticatorInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A service credential with the comma-separated scopes of its request header,
 * like an API key restricted to some resources.
 */
final readonly class ScopedCredentialAuthenticator implements RequestHeaderAuthenticatorInterface
{
    public const HEADER = 'X-Test-Scopes';

    public function authenticate(ServerRequestInterface $request): AuthenticationResult
    {
        if (!$request->hasHeader(self::HEADER)) {
            return AuthenticationResult::notApplicable();
        }

        return AuthenticationResult::authenticated(new Principal(
            isService: true,
            serviceLabel: 'scoped',
            scopes: array_map(trim(...), explode(',', $request->getHeaderLine(self::HEADER))),
            source: 'test',
        ));
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function getRequestHeaders(): array
    {
        return [self::HEADER];
    }
}
