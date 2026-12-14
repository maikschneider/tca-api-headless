<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\DataAccess\DataRepository;
use MaikSchneider\TcaApi\OperationHandler\GetItemHandler;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApi\Serializer\HydraResponseBuilder;
use MaikSchneider\TcaApi\Serializer\ResourceSerializer;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\Composition\ErrorPage;
use MaikSchneider\TcaApiHeadless\Composition\PageDelivery;
use MaikSchneider\TcaApiHeadless\EventListener\BuildNavigationTree;
use MaikSchneider\TcaApiHeadless\Navigation\NavigationQuery;
use MaikSchneider\TcaApiHeadless\Navigation\PageTree;
use MaikSchneider\TcaApiHeadless\PageTitle\PageTitle;
use MaikSchneider\TcaApiHeadless\Plugin\DomainPlugins;
use MaikSchneider\TcaApiHeadless\Routing\PathRedirect;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Routing\RouteNotFoundException;
use TYPO3\CMS\Core\Routing\SiteRouteResult;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Serves the page resources of the add-on: a page is only delivered as
 * PageDelivery allows, and only in a language the frontend serves it in;
 * otherwise it answers like a missing record.
 *
 * The page collection is no listing but the lookup of one page by its path,
 * resolved by the site router like a frontend request in the request language.
 * As in the frontend, a redirect of EXT:redirects for the path comes first. The
 * page found carries the route arguments its domain plugins allow, see
 * DomainPlugins, and the title of its URL, which may name the record of a
 * route, see PageTitle.
 *
 * A page that is not found, by its uid or its path, comes with the error page
 * the site configures for a 404, see ErrorPage. The status stays: 404 for the
 * page, 200 with an empty collection for the path.
 *
 * @internal
 */
final readonly class HeadlessPageHandler implements OperationHandlerInterface
{
    public const RESOURCES = ['headless_pages', 'headless_navigation'];

    public const LOOKUP_RESOURCE = 'headless_pages';

    /** The page found carries the route arguments its domain plugins allow under this key. */
    public const PLUGINS = 'plugins';

    /** The page found carries the title of its URL under this key, see PageTitle. */
    public const TITLE = 'title';

    public function __construct(
        private GetItemHandler $getItemHandler,
        private HydraResponseBuilder $hydraResponseBuilder,
        private DataRepository $dataRepository,
        private ResourceSerializer $serializer,
        private PageDelivery $pageDelivery,
        private PathRedirect $pathRedirect,
        private CacheDependencies $cacheDependencies,
        private ErrorPage $errorPage,
        private DomainPlugins $domainPlugins,
        private PageTitle $pageTitle,
    ) {
    }

    public function supports(ServerRequestInterface $request, string $operation, ApiDefinition $config): bool
    {
        return match ($operation) {
            'show' => \in_array($config->resourceName, self::RESOURCES, true),
            'list' => $config->resourceName === self::LOOKUP_RESOURCE,
            default => false,
        };
    }

    public function handle(ServerRequestInterface $request, ApiDefinition $config): ResponseInterface
    {
        // A site base without host is served on any host, and URLs complete with the one of the request.
        $site = $request->getAttribute('site');
        if ($site instanceof Site && $site->getBase()->getHost() === '') {
            $this->cacheDependencies->skip();
        }

        if ($request->getAttribute('tca_api.operation') === 'list') {
            return $this->lookUp($request, $config);
        }

        $invalidParameter = $config->resourceName === BuildNavigationTree::RESOURCE ? NavigationQuery::invalidParameter($request) : null;
        if ($invalidParameter !== null) {
            return $this->hydraResponseBuilder->buildError(400, \sprintf('The query parameter "%s" must be a positive integer.', $invalidParameter), 'Bad Request');
        }

        $pageUid = (int)$request->getAttribute('tca_api.uid');
        $response = !$this->pageDelivery->isServedInRequestLanguage($pageUid, $request)
            || ($config->resourceName === BuildNavigationTree::RESOURCE && self::isSpacer($pageUid))
            ? $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found')
            : $this->getItemHandler->handle($request, $config);
        if ($response->getStatusCode() !== 404 || $config->resourceName !== self::LOOKUP_RESOURCE) {
            return $response;
        }

        $errorPage = $this->errorPage->compose($request, $config);
        if ($errorPage === null) {
            return $response;
        }
        $error = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return $this->hydraResponseBuilder->buildItem([...$error, ErrorPage::PROPERTY => $errorPage])->withStatus(404);
    }

    /**
     * A spacer is listed in navigation trees, but no page to start one from.
     * The rootline was read by PageDelivery already.
     */
    private static function isSpacer(int $pageUid): bool
    {
        $rootline = GeneralUtility::makeInstance(RootlineUtility::class, $pageUid)->get();

        return PageTree::isSpacer(reset($rootline) ?: []);
    }

    public function getPriority(): int
    {
        return 100;
    }

    /**
     * A collection of the page at the given path, or an empty one carrying the
     * redirect for the path. Without a path there is nothing to look up: pages
     * are never enumerated.
     */
    private function lookUp(ServerRequestInterface $request, ApiDefinition $config): ResponseInterface
    {
        $path = $request->getQueryParams()['path'] ?? null;
        if (!\is_string($path) || trim($path) === '') {
            return $this->hydraResponseBuilder->buildError(400, 'The query parameter "path" is required.', 'Bad Request');
        }

        $baseUrl = (string)$request->getAttribute('tca_api.api_prefix', '/_api') . '/' . $config->resourceName;
        $tail = ltrim(trim($path), '/');
        $uri = $this->frontendUri($tail, $request);
        $redirect = $uri !== null ? $this->pathRedirect->find($uri, $request) : null;
        $pageArguments = null;
        if ($uri !== null && $redirect === null) {
            $this->domainPlugins->dependOnRecords();
            $pageArguments = $this->resolvePath($uri, $tail, $request);
        }
        $pageUid = $pageArguments?->getPageId();
        $members = [];
        if ($pageUid !== null && $this->pageDelivery->isServedInRequestLanguage($pageUid, $request)) {
            $language = $request->getAttribute('tca_api.language');
            $this->cacheDependencies->expireWithRecords($config->table, [], $config, $language, $pageUid);
            $row = $this->dataRepository->findById($config->table, $pageUid, $config, $language);
            if ($row !== null) {
                $member = $this->serializer->serialize($row, $config, $baseUrl, [], ['__request' => $request], operation: 'list');
                $member[self::TITLE] = $this->pageTitle->of($pageUid, $request, $pageArguments);
                $plugins = $this->domainPlugins->routeArguments($pageArguments->getRouteArguments(), (string)$request->getAttribute('tca_api.api_prefix', '/_api'));
                if ($plugins !== []) {
                    $member[self::PLUGINS] = (object)$plugins;
                }
                $members[] = $member;
            }
        }

        $response = $this->hydraResponseBuilder->buildCollection($members, \count($members), $baseUrl, 1, 1, ['path' => $path]);
        $extra = [];
        if ($redirect !== null) {
            $extra['redirect'] = $redirect;
        } elseif ($members === []) {
            $extra[ErrorPage::PROPERTY] = $this->errorPage->compose($request, $config);
        }
        $extra = array_filter($extra, static fn (mixed $value): bool => $value !== null);
        if ($extra === []) {
            return $response;
        }
        $collection = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return $this->hydraResponseBuilder->buildItem([...$collection, ...$extra]);
    }

    /**
     * The frontend URL of the path below the base of the request language. A
     * base without a scheme or host is served with the one of the request.
     */
    private function frontendUri(string $tail, ServerRequestInterface $request): ?UriInterface
    {
        $language = $request->getAttribute('language');
        // A query string or fragment is not part of a page path.
        if (!$language instanceof SiteLanguage || strpbrk($tail, '?#') !== false) {
            return null;
        }

        $base = $language->getBase();
        $uri = $base->withPath(rtrim($base->getPath(), '/') . '/' . $tail);
        $requestUri = $request->getUri();
        if ($uri->getScheme() === '') {
            $uri = $uri->withScheme($requestUri->getScheme());
        }
        if ($uri->getHost() === '') {
            $uri = $uri->withHost($requestUri->getHost())->withPort($requestUri->getPort());
        }

        return $uri;
    }

    /**
     * The page the frontend would serve at the URL, with the arguments of its
     * route enhancers. The router ignores visibility; the caller checks it.
     */
    private function resolvePath(UriInterface $uri, string $tail, ServerRequestInterface $request): ?PageArguments
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            return null;
        }

        // A fresh request: query parameters of the API request (e.g. "id") must not steer the router.
        $routeRequest = new ServerRequest($uri, 'GET');

        try {
            $result = $site->getRouter()->matchRequest($routeRequest, new SiteRouteResult($uri, $site, $language, $tail));
        } catch (RouteNotFoundException) {
            return null;
        }

        return $result instanceof PageArguments ? $result : null;
    }
}
