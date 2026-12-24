<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Mcp;

use MaikSchneider\TcaApi\Security\Authentication\AuthenticationResult;
use MaikSchneider\TcaApi\Security\Authentication\Principal;
use MaikSchneider\TcaApi\Security\Authentication\RequestHeaderAuthenticatorInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Bearer test-admin is a credential of the backend administrator 2, like an
 * API key of EXT:api_key bound to that user.
 */
final readonly class BearerCredentialAuthenticator implements RequestHeaderAuthenticatorInterface
{
    public const TOKEN = 'test-admin';

    public function authenticate(ServerRequestInterface $request): AuthenticationResult
    {
        if ($request->getAttribute(CredentialAttribute::NAME) === true) {
            return AuthenticationResult::failed('Bearer', 'Rejected credential attribute');
        }
        if ($request->getHeaderLine('Authorization') !== 'Bearer ' . self::TOKEN) {
            return AuthenticationResult::notApplicable();
        }

        return AuthenticationResult::authenticated(new Principal(
            backendUserUid: 2,
            backendUsername: 'admin',
            isBackendAdmin: true,
            isService: true,
            serviceLabel: 'bearer',
            scopes: ['headless_pages:read', 'headless_pages:preview', 'headless_markdown:read', 'headless_markdown:preview', 'headless_navigation:read', 'headless_navigation:preview'],
            source: 'test',
        ));
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function getRequestHeaders(): array
    {
        return ['Authorization'];
    }
}
