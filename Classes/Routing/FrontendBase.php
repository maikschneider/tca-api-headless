<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Routing;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Page URLs on the frontend base of a site (site setting
 * tca_api_headless.frontendBase) instead of its site base, for a frontend
 * served from another host than TYPO3. The path below the site base is kept,
 * so language bases and route enhancers apply as before. Without a frontend
 * base, URLs are the ones the site router generates.
 *
 * @internal
 */
final readonly class FrontendBase
{
    public const SETTING = 'tca_api_headless.frontendBase';

    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    /**
     * The absolute URL of a page in a language, with an optional section. The
     * router takes a page row in that language as it is, without reading the
     * page again. A base without host gives a root-relative URL, which gets the
     * origin of the request. Parameters go to the route enhancers.
     *
     * @param int|array<string, mixed> $page
     * @param array<string, mixed> $parameters
     */
    public function pageUrl(int|array $page, Site $site, SiteLanguage $language, ServerRequestInterface $request, string $fragment = '', array $parameters = []): string
    {
        return $this->withRequestOrigin(
            $this->move((string)$site->getRouter()->generateUri($page, ['_language' => $language] + $parameters, $fragment, RouterInterface::ABSOLUTE_URL), $site),
            $request,
        );
    }

    /**
     * The absolute URL of the base of a language, with a trailing slash.
     */
    public function languageBase(Site $site, SiteLanguage $language, ServerRequestInterface $request): string
    {
        return $this->base($language->getBase(), $site, $request);
    }

    /**
     * The absolute URL of the base of a site, with a trailing slash.
     */
    public function siteBase(Site $site, ServerRequestInterface $request): string
    {
        return $this->base($site->getBase(), $site, $request);
    }

    private function base(UriInterface $base, Site $site, ServerRequestInterface $request): string
    {
        $url = $this->withRequestOrigin($this->move((string)$base, $site), $request);
        if (str_starts_with($url, '//')) {
            $url = $request->getUri()->getScheme() . ':' . $url;
        }

        return str_ends_with($url, '/') ? $url : $url . '/';
    }

    /**
     * A URL below the site base moved to the frontend base; any other URL as it is.
     * A site base without host is served on the host of the request: a URL on
     * another host is not below it, nor is one with a host when no request URI is given.
     */
    public function move(string $url, Site $site, ?UriInterface $requestUri = null): string
    {
        $frontendBase = $this->of($site);
        if ($frontendBase === null) {
            return $url;
        }

        $uri = new Uri($url);
        $base = $site->getBase();
        $origin = $base->getHost() !== '' ? $base : $requestUri;
        $local = ($base->getHost() === '' && $uri->getHost() === '')
            || ($origin !== null && strcasecmp($uri->getHost(), $origin->getHost()) === 0 && $uri->getPort() === $origin->getPort());
        if (!$local) {
            return $url;
        }
        $basePath = rtrim($base->getPath(), '/');
        $path = $uri->getPath();
        if ($path !== $basePath && !str_starts_with($path, $basePath . '/')) {
            return $url;
        }

        return rtrim($frontendBase, '/') . substr($path, \strlen($basePath))
            . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '')
            . ($uri->getFragment() !== '' ? '#' . $uri->getFragment() : '');
    }

    /**
     * Scheme, host and port of the frontend base, or null without one.
     */
    public function origin(Site $site): ?string
    {
        $frontendBase = $this->of($site);
        if ($frontendBase === null) {
            return null;
        }
        $uri = new Uri($frontendBase);

        return $uri->getScheme() . '://' . $uri->getHost() . ($uri->getPort() !== null ? ':' . $uri->getPort() : '');
    }

    private function withRequestOrigin(string $url, ServerRequestInterface $request): string
    {
        $normalizedParams = $request->getAttribute('normalizedParams');
        if (str_starts_with($url, '/') && !str_starts_with($url, '//') && $normalizedParams instanceof NormalizedParams) {
            return $normalizedParams->getRequestHost() . $url;
        }

        return $url;
    }

    /**
     * The frontend base, or null when the site has none. Like an invalid URL
     * setting in core, an invalid value is logged and treated as unset.
     */
    private function of(Site $site): ?string
    {
        $value = trim((string)$site->getSettings()->get(self::SETTING, ''));
        if ($value === '') {
            return null;
        }

        if (!self::isBaseUrl($value)) {
            $this->logger->warning('Invalid frontend base of site "{site}", using the site base: {value}', ['site' => $site->getIdentifier(), 'value' => $value]);
            return null;
        }

        return $value;
    }

    /**
     * Whether a value is an absolute http(s) URL without query and fragment.
     */
    public static function isBaseUrl(string $value): bool
    {
        $parts = parse_url($value);

        return filter_var($value, FILTER_VALIDATE_URL) !== false
            && \is_array($parts)
            && \in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && ($parts['host'] ?? '') !== ''
            && !isset($parts['query'])
            && !isset($parts['fragment']);
    }
}
