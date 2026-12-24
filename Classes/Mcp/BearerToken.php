<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Mcp;

use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal
 */
final class BearerToken
{
    public static function isPresent(ServerRequestInterface $request): bool
    {
        return preg_match('/^Bearer\s+\S+\s*$/i', self::authorization($request)) === 1;
    }

    /**
     * Read like EXT:api_key does: Apache may hand the header to PHP only as
     * REDIRECT_HTTP_AUTHORIZATION after TYPO3's front-controller rewrite.
     */
    public static function authorization(ServerRequestInterface $request): string
    {
        $authorization = $request->getHeaderLine('Authorization');

        return $authorization !== '' ? $authorization : (string)($request->getServerParams()['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    }
}
