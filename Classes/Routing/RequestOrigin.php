<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Routing;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Whether a browser request comes from the site's own origin, the origin of
 * its frontend base or one of the given origins. Without an Origin header a
 * cross-site request is rejected; other clients send neither.
 *
 * @internal
 */
final readonly class RequestOrigin
{
    public function __construct(
        private FrontendBase $frontendBase,
    ) {
    }

    /**
     * @param array<array-key, mixed> $allowedOrigins
     */
    public function isAllowed(ServerRequestInterface $request, Site $site, array $allowedOrigins = []): bool
    {
        $origin = $request->getHeaderLine('Origin');
        if ($origin === '') {
            return strtolower($request->getHeaderLine('Sec-Fetch-Site')) !== 'cross-site';
        }
        $uri = $request->getUri();
        $allowed = [
            $uri->getScheme() . '://' . $uri->getAuthority(),
            $this->frontendBase->origin($site),
            ...array_map(static fn (mixed $value): string => rtrim((string)$value, '/'), $allowedOrigins),
        ];

        return $origin !== 'null' && \in_array($origin, $allowed, true);
    }
}
