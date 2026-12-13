<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Dispatcher\RequestContext;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApi\Serializer\HydraResponseBuilder;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use MaikSchneider\TcaApiHeadless\Sitemap\SitemapReader;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The sitemaps of the request site in the request language, as JSON or, with
 * format=xml, as sitemap XML: without the sitemap parameter the index of all
 * sitemap pages, with it one page of the URLs of that sitemap. The XML index
 * links to sitemap.xml below the base of the language on the frontend, which
 * the frontend answers by passing its query on to this resource.
 *
 * @phpstan-import-type Url from SitemapReader
 *
 * @internal
 */
final readonly class HeadlessSitemapHandler implements OperationHandlerInterface
{
    public const RESOURCE = 'headless_sitemap';

    public const ITEMS_PER_PAGE_SETTING = 'tca_api_headless.sitemap.itemsPerPage';

    public const DEFAULT_ITEMS_PER_PAGE = 1000;

    public const FRONTEND_PATH = 'sitemap.xml';

    private const NAMESPACE = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    public function __construct(
        private SitemapReader $sitemapReader,
        private FrontendBase $frontendBase,
        private HydraResponseBuilder $hydraResponseBuilder,
        private ResponseFactoryInterface $responseFactory,
        private CacheDependencies $cacheDependencies,
    ) {
    }

    public function supports(ServerRequestInterface $request, string $operation, ApiDefinition $config): bool
    {
        return $config->resourceName === self::RESOURCE;
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function handle(ServerRequestInterface $request, ApiDefinition $config): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            return $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found');
        }
        // A site base without host is served on any host, and URLs complete with the one of the request.
        if ($site->getBase()->getHost() === '') {
            $this->cacheDependencies->skip();
        }

        $parameters = $request->getQueryParams();
        $xml = ($parameters['format'] ?? null) === 'xml';
        $key = $parameters['sitemap'] ?? null;
        $page = self::positiveInteger($parameters['page'] ?? '1');
        if ((isset($parameters['format']) && !$xml) || ($key !== null && !\is_string($key)) || $page === null || ($key === null && isset($parameters['page']))) {
            return $this->hydraResponseBuilder->buildError(400, 'The query parameters "sitemap", "page" and "format" are invalid: "page" needs "sitemap", "format" can only be "xml".', 'Bad Request');
        }

        $itemsPerPage = max(1, (int)$site->getSettings()->get(self::ITEMS_PER_PAGE_SETTING, self::DEFAULT_ITEMS_PER_PAGE));
        if ($key === null) {
            $index = $this->index($config, $request, $itemsPerPage);

            return $xml ? $this->xmlIndex($index, $this->frontendBase->languageBase($site, $language, $request)) : $this->hydraResponseBuilder->buildItem([
                'sitemaps' => array_map(static fn (array $entry): array => array_replace($entry, ['lastModified' => self::date($entry['lastModified'])]), $index),
            ]);
        }

        $urls = $this->sitemapReader->urls($key, $config, $request);
        $totalPages = max(1, (int)ceil(\count($urls ?? []) / $itemsPerPage));
        if ($urls === null || $page > $totalPages) {
            return $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found');
        }
        $urls = \array_slice($urls, ($page - 1) * $itemsPerPage, $itemsPerPage);

        return $xml ? $this->xmlUrls($urls) : $this->hydraResponseBuilder->buildItem([
            'sitemap' => $key,
            'page' => $page,
            'totalPages' => $totalPages,
            'urls' => array_map(static fn (array $url): array => array_replace($url, ['lastModified' => self::date($url['lastModified'])]), $urls),
        ]);
    }

    /**
     * Every page of every sitemap that has URLs, each with the last
     * modification of its sitemap, like EXT:seo's sitemap index.
     *
     * @return list<array{sitemap: string, page: int, lastModified: int}>
     */
    private function index(ApiDefinition $config, ServerRequestInterface $request, int $itemsPerPage): array
    {
        $site = $request->getAttribute('site');
        \assert($site instanceof Site);
        $index = [];
        foreach ($this->sitemapReader->keys(new RequestContext($site->getSettings(), $request)) as $key) {
            $urls = $this->sitemapReader->urls($key, $config, $request) ?? [];
            $lastModified = max([0, ...array_column($urls, 'lastModified')]);
            for ($page = 1; $page <= (int)ceil(\count($urls) / $itemsPerPage); $page++) {
                $index[] = ['sitemap' => $key, 'page' => $page, 'lastModified' => $lastModified];
            }
        }

        return $index;
    }

    /**
     * @param list<array{sitemap: string, page: int, lastModified: int}> $index
     */
    private function xmlIndex(array $index, string $languageBase): ResponseInterface
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $root = $document->appendChild($document->createElementNS(self::NAMESPACE, 'sitemapindex'));
        foreach ($index as $entry) {
            $sitemap = $root->appendChild($document->createElementNS(self::NAMESPACE, 'sitemap'));
            $query = http_build_query(['sitemap' => $entry['sitemap'], 'page' => $entry['page']], '', '&', PHP_QUERY_RFC3986);
            $this->append($sitemap, 'loc', $languageBase . self::FRONTEND_PATH . '?' . $query);
            $this->append($sitemap, 'lastmod', self::date($entry['lastModified']));
        }

        return $this->xml($document);
    }

    /**
     * @param list<Url> $urls
     */
    private function xmlUrls(array $urls): ResponseInterface
    {
        $document = new \DOMDocument('1.0', 'UTF-8');
        $root = $document->appendChild($document->createElementNS(self::NAMESPACE, 'urlset'));
        foreach ($urls as $url) {
            $element = $root->appendChild($document->createElementNS(self::NAMESPACE, 'url'));
            $this->append($element, 'loc', $url['loc']);
            $this->append($element, 'lastmod', self::date($url['lastModified']));
            $this->append($element, 'changefreq', $url['changefreq']);
            // Like EXT:seo, a priority of 0 is left out.
            $this->append($element, 'priority', $url['priority'] > 0 ? (string)$url['priority'] : null);
        }

        return $this->xml($document);
    }

    private function append(\DOMNode $parent, string $name, ?string $value): void
    {
        if ($value !== null && $parent->ownerDocument instanceof \DOMDocument) {
            $element = $parent->ownerDocument->createElementNS(self::NAMESPACE, $name);
            $element->appendChild($parent->ownerDocument->createTextNode($value));
            $parent->appendChild($element);
        }
    }

    private function xml(\DOMDocument $document): ResponseInterface
    {
        $response = $this->responseFactory->createResponse(200)->withHeader('Content-Type', 'application/xml; charset=utf-8');
        $response->getBody()->write((string)$document->saveXML());

        return $response;
    }

    private static function date(int $timestamp): ?string
    {
        return $timestamp > 0 ? date(DATE_ATOM, $timestamp) : null;
    }

    private static function positiveInteger(mixed $value): ?int
    {
        return \is_string($value) && preg_match('/^[1-9]\d{0,8}\z/', $value) === 1 ? (int)$value : null;
    }
}
