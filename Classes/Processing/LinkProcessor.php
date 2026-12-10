<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Processing;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Serializer\Processing\ColumnProcessorInterface;
use MaikSchneider\TcaApi\Serializer\Processing\LinkLanguageResolver;
use MaikSchneider\TcaApi\Serializer\Processing\TypoLinkProcessor;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Sends a typolink column as {href, target, title}, or null when its URL doesn't
 * resolve to an absolute http(s), mailto or tel URL. Target and title are null
 * when the typolink doesn't set them.
 */
final readonly class LinkProcessor implements ColumnProcessorInterface
{
    private const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    public function __construct(
        private TypoLinkCodecService $typoLinkCodecService,
        private TypoLinkProcessor $typoLinkProcessor,
        private LinkService $linkService,
        private SiteFinder $siteFinder,
        private FrontendBase $frontendBase,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @return array{href: string, target: ?string, title: ?string}|null
     */
    public function process(mixed $value, ColumnDefinition $config, array $context): ?array
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }

        $parts = $this->typoLinkCodecService->decode($value);
        $href = $this->url($parts['url'], $config, $context);
        if ($href === null) {
            return null;
        }

        return [
            'href' => $href,
            'target' => $parts['target'] !== '' ? $parts['target'] : null,
            'title' => $parts['title'] !== '' ? $parts['title'] : null,
        ];
    }

    /**
     * Resolves a link URL like a typolink field (pages in the request language, on
     * the frontend base of their site) and makes root-relative links absolute:
     * files against the request host, other links against the frontend base of
     * the request site or, without one, the request host.
     *
     * @param array<string, mixed> $context
     * @internal
     */
    public function url(string $link, ColumnDefinition $config, array $context): ?string
    {
        $url = $this->typoLinkProcessor->process($link, $config, $context);
        $isFile = \is_string($url) && str_starts_with($url, 't3://');
        if ($isFile) {
            $url = $this->fileUrl($url);
        }
        if (!\is_string($url) || $url === '') {
            return null;
        }

        if (!$isFile) {
            $url = $this->onFrontendBase($link, $url);
        }
        $request = LinkLanguageResolver::contextRequest($context);
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            $site = $request?->getAttribute('site');
            $origin = !$isFile && $site instanceof Site ? $this->frontendBase->origin($site) : null;
            if ($origin === null) {
                $normalizedParams = $request?->getAttribute('normalizedParams');
                if (!$normalizedParams instanceof NormalizedParams) {
                    return null;
                }
                $origin = $normalizedParams->getRequestHost();
            }
            $url = $origin . $url;
        }

        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));

        return \in_array($scheme, self::LINK_SCHEMES, true) ? $url : null;
    }

    /**
     * A page link's URL on the frontend base of the page's site.
     */
    private function onFrontendBase(string $link, string $url): string
    {
        try {
            $linkDetails = $this->linkService->resolve($link);
        } catch (\Exception) {
            return $url;
        }
        if (($linkDetails['type'] ?? null) !== LinkService::TYPE_PAGE) {
            return $url;
        }
        try {
            $site = $this->siteFinder->getSiteByPageId((int)($linkDetails['pageuid'] ?? 0));
        } catch (SiteNotFoundException) {
            return $url;
        }

        return $this->frontendBase->move($url, $site);
    }

    private function fileUrl(string $link): ?string
    {
        try {
            $file = $this->linkService->resolve($link)['file'] ?? null;
        } catch (\Exception) {
            return null;
        }
        if (!$file instanceof File) {
            return null;
        }

        $publicUrl = $file->getPublicUrl();
        if ($publicUrl === null || parse_url($publicUrl, PHP_URL_SCHEME) !== null) {
            return $publicUrl;
        }

        return '/' . ltrim($publicUrl, '/');
    }
}
