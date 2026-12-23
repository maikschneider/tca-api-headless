<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;

/**
 * Marks every API response of a headless site to a logged-in frontend user
 * as private: it may hold what only the user's groups see, and a shared
 * cache keys by URL, not by session.
 *
 * @internal
 */
final readonly class PrivateUserResponses implements MiddlewareInterface
{
    public function __construct(
        private Context $context,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if (!$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn', false) || HeadlessApiPath::prefix($request) === null) {
            return $response;
        }
        if (in_array('no-store', array_map(trim(...), explode(',', strtolower($response->getHeaderLine('Cache-Control')))), true)) {
            return $response;
        }

        return $response->withHeader('Cache-Control', 'private, no-store');
    }
}
