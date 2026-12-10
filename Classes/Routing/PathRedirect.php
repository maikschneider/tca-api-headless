<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Routing;

use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\RouteNotFoundException;
use TYPO3\CMS\Core\Routing\SiteMatcher;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Redirects\Http\Middleware\RedirectHandler;

/**
 * The redirect EXT:redirects answers a frontend URL with. Its own middleware
 * decides, so source host and path, regular expressions, schedule, target
 * resolution and hit counting are the frontend's. A target below the site
 * base is moved to the frontend base. Without EXT:redirects there is none.
 *
 * @internal
 */
final readonly class PathRedirect
{
    public function __construct(
        private FrontendBase $frontendBase,
        private SiteMatcher $siteMatcher,
        private CacheDependencies $cacheDependencies,
    ) {
    }

    /**
     * @return array{url: string, statusCode: int}|null
     */
    public function find(UriInterface $uri, ServerRequestInterface $request): ?array
    {
        if (!ExtensionManagementUtility::isLoaded('redirects')) {
            return null;
        }
        // Any redirect can match the URL, so a cached lookup depends on all of them.
        $this->cacheDependencies->addTag('sys_redirect');
        $this->cacheDependencies->expireWithTable('sys_redirect');

        $noRedirect = new Response();
        $fallback = new class($noRedirect) implements RequestHandlerInterface {
            public function __construct(private readonly ResponseInterface $response)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
        // Query parameters of the API request would be kept by redirects that keep query parameters.
        $frontendRequest = $request->withUri($uri)->withQueryParams([]);
        $response = GeneralUtility::makeInstance(RedirectHandler::class)->process($frontendRequest, $fallback);
        if ($response === $noRedirect || !$response->hasHeader('location')) {
            return null;
        }

        $url = (string)$this->absolute(new Uri($response->getHeaderLine('location')), $uri);
        $site = $request->getAttribute('site');

        $moved = $site instanceof Site ? $this->frontendBase->move($url, $site, $uri) : $url;
        // Only page targets move: files and other endpoints on TYPO3 keep their URLs.
        if ($moved !== $url && $this->isPage($url, $request)) {
            $url = $moved;
        }

        return ['url' => $url, 'statusCode' => $response->getStatusCode()];
    }

    private function isPage(string $url, ServerRequestInterface $request): bool
    {
        $targetRequest = $request->withUri(new Uri($url))->withQueryParams([]);
        try {
            $route = $this->siteMatcher->matchRequest($targetRequest);
            $site = $route instanceof SiteRouteResult ? $route->getSite() : null;
            if (!$site instanceof Site) {
                return false;
            }
            $site->getRouter()->matchRequest($targetRequest, $route);
        } catch (RouteNotFoundException) {
            return false;
        }

        return true;
    }

    /**
     * EXT:redirects completes a relative target with the host only.
     */
    private function absolute(UriInterface $target, UriInterface $uri): UriInterface
    {
        if ($target->getScheme() !== '') {
            return $target;
        }
        $target = $target->withScheme($uri->getScheme());
        if ($target->getHost() === '') {
            $target = $target->withHost($uri->getHost());
        }
        if ($target->getHost() === $uri->getHost() && $target->getPort() === null) {
            $target = $target->withPort($uri->getPort());
        }

        return $target;
    }
}
