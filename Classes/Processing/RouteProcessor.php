<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Processing;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Configuration\RouteDefinition;
use MaikSchneider\TcaApi\Serializer\Processing\ColumnProcessorInterface;
use MaikSchneider\TcaApi\Serializer\Processing\LinkLanguageResolver;
use MaikSchneider\TcaApi\Serializer\Processing\PlaceholderResolver;
use MaikSchneider\TcaApi\Serializer\Processing\RouteEnhancerProcessor;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Sends the URL of the column's route like TCA API's RouteEnhancerProcessor
 * (the route enhancers of the target page apply, in the request language), but
 * always absolute and on the frontend base of the target page's site; null when
 * the target page is not visible or the route has no URL. A cached response
 * depends on the target page.
 */
final readonly class RouteProcessor implements ColumnProcessorInterface
{
    public function __construct(
        private RouteEnhancerProcessor $routeEnhancerProcessor,
        private PlaceholderResolver $placeholderResolver,
        private SiteFinder $siteFinder,
        private FrontendBase $frontendBase,
        private CacheDependencies $cacheDependencies,
        private Context $typo3Context,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function process(mixed $value, ColumnDefinition $config, array $context): ?string
    {
        $route = $config->route;
        if ($route === null) {
            return null;
        }

        $request = LinkLanguageResolver::contextRequest($context);
        $pageId = $this->targetPage($route, $context);
        if ($pageId === null) {
            return null;
        }
        $this->cacheDependencies->dependOnPage($pageId);
        // The router generates a URL for a page it doesn't find, too.
        if (GeneralUtility::makeInstance(PageRepository::class, $this->typo3Context)->getPage($pageId, true) === []) {
            return null;
        }

        // Only an absolute URL below a site base with host can be moved onto the frontend base.
        $absoluteRoute = new RouteDefinition($route->pid, $route->extension, $route->plugin, $route->controller, $route->action, $route->arguments, $route->parameters, true, $route->fragment);
        $url = $this->routeEnhancerProcessor->process($value, new ColumnDefinition(groups: null, route: $absoluteRoute), $context);
        if (!\is_string($url) || $url === '') {
            return null;
        }

        $site = $this->site($pageId);
        if ($site !== null) {
            $url = $this->frontendBase->move($url, $site, $request?->getUri());
        }
        // A site base without host gives a root-relative URL.
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            $normalizedParams = $request?->getAttribute('normalizedParams');
            if (!$normalizedParams instanceof NormalizedParams) {
                return null;
            }
            $url = $normalizedParams->getRequestHost() . $url;
        }

        return $url;
    }

    /**
     * The route's target page, resolved like RouteEnhancerProcessor does.
     *
     * @param array<string, mixed> $context
     */
    private function targetPage(RouteDefinition $route, array $context): ?int
    {
        $site = LinkLanguageResolver::contextRequest($context)?->getAttribute('site');
        $rawRow = \is_array($context['rawRow'] ?? null) ? $context['rawRow'] : [];
        $pageId = $this->placeholderResolver->resolve($route->pid, $rawRow, $site instanceof Site ? $site->getSettings() : null);
        if (\is_string($pageId) && ctype_digit($pageId)) {
            $pageId = (int)$pageId;
        }

        return \is_int($pageId) && $pageId > 0 ? $pageId : null;
    }

    private function site(int $pageId): ?Site
    {
        try {
            return $this->siteFinder->getSiteByPageId($pageId);
        } catch (SiteNotFoundException) {
            return null;
        }
    }
}
