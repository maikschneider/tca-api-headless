<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Processing;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Serializer\Processing\ColumnProcessorInterface;
use MaikSchneider\TcaApi\Serializer\Processing\LinkLanguageResolver;
use MaikSchneider\TcaApi\Serializer\Processing\PlaceholderResolver;
use MaikSchneider\TcaApi\Serializer\Processing\RouteEnhancerProcessor;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Sends the URL of the column's route like TCA API's RouteEnhancerProcessor
 * (the route enhancers of the target page apply, in the request language), but
 * always absolute and on the frontend base of the target page's site; null when
 * the route has no URL.
 */
final readonly class RouteProcessor implements ColumnProcessorInterface
{
    public function __construct(
        private RouteEnhancerProcessor $routeEnhancerProcessor,
        private PlaceholderResolver $placeholderResolver,
        private SiteFinder $siteFinder,
        private FrontendBase $frontendBase,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function process(mixed $value, ColumnDefinition $config, array $context): ?string
    {
        $url = $this->routeEnhancerProcessor->process($value, $config, $context);
        if (!\is_string($url) || $url === '') {
            return null;
        }

        $request = LinkLanguageResolver::contextRequest($context);
        $site = $this->targetSite($config, $context);
        if ($site !== null) {
            $url = $this->frontendBase->move($url, $site, $request?->getUri());
        }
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
     * The site of the route's target page, resolved like RouteEnhancerProcessor does.
     *
     * @param array<string, mixed> $context
     */
    private function targetSite(ColumnDefinition $config, array $context): ?Site
    {
        $site = LinkLanguageResolver::contextRequest($context)?->getAttribute('site');
        $rawRow = \is_array($context['rawRow'] ?? null) ? $context['rawRow'] : [];
        $pageId = $this->placeholderResolver->resolve($config->route?->pid, $rawRow, $site instanceof Site ? $site->getSettings() : null);
        try {
            return $this->siteFinder->getSiteByPageId((int)$pageId);
        } catch (SiteNotFoundException) {
            return null;
        }
    }
}
