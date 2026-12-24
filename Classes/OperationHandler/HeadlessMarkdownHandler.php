<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Dispatcher\RequestContext;
use MaikSchneider\TcaApi\Dispatcher\RequestDispatcher;
use MaikSchneider\TcaApi\Enum\AccessRole;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApi\Security\AccessController;
use MaikSchneider\TcaApi\Serializer\HydraResponseBuilder;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\Markdown\PageMarkdown;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * A page as Markdown, see PageMarkdown: by its uid or, like the page lookup,
 * by its path. The page is composed by HeadlessPageHandler as headless_pages
 * shows it, so visibility, language availability and preview are the same;
 * every answer other than a page is its Hydra error. A path that finds no
 * page, a redirect, or a page with plugin route arguments (a record the page
 * shows, which the Markdown wouldn't) answers 404.
 *
 * Who may not read headless_pages may not read its Markdown either, a site
 * that doesn't serve headless_pages serves none, and a preview needs
 * headless_pages to allow previews.
 *
 * @internal
 */
final readonly class HeadlessMarkdownHandler implements OperationHandlerInterface
{
    public const RESOURCE = 'headless_markdown';

    public const CONTENT_TYPE = 'text/markdown; charset=utf-8';

    public function __construct(
        private HeadlessPageHandler $pageHandler,
        private ApiRegistry $apiRegistry,
        private AccessController $accessController,
        private HydraResponseBuilder $hydraResponseBuilder,
        private ResponseFactoryInterface $responseFactory,
        private CacheDependencies $cacheDependencies,
    ) {
    }

    public function supports(ServerRequestInterface $request, string $operation, ApiDefinition $config): bool
    {
        return $config->resourceName === self::RESOURCE && \in_array($operation, ['list', 'show'], true);
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function handle(ServerRequestInterface $request, ApiDefinition $config): ResponseInterface
    {
        $pages = $this->apiRegistry->get(HeadlessPageHandler::LOOKUP_RESOURCE);
        $site = $request->getAttribute('site');
        $context = $site instanceof Site ? new RequestContext($site->getSettings(), $request) : null;
        if ($pages === null || $context === null || !$context->isDefinitionEnabled($pages) || !$context->isResourceAllowed($pages->resourceName)) {
            return $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found');
        }
        $lookUp = $request->getAttribute('tca_api.operation') === 'list';
        $previews = $request->getAttribute(RequestDispatcher::PREVIEW_ATTRIBUTE) === true;
        $operations = $lookUp ? ['list', 'show'] : ['show'];
        if (($previews && !$pages->preview) || !$this->mayRead($pages, $operations, $request)) {
            return $this->hydraResponseBuilder->buildError(403, 'Access Denied', 'Access Denied');
        }
        // A cache hit is answered without this handler, so without the role check above.
        if (!self::isPublic($pages, $operations)) {
            $this->cacheDependencies->skip();
        }

        $pageUid = (int)$request->getAttribute('tca_api.uid');
        if ($lookUp) {
            $lookup = $this->pageHandler->handle($request, $pages);
            if ($lookup->getStatusCode() !== 200) {
                return $lookup;
            }
            $member = json_decode((string)$lookup->getBody(), true, 512, JSON_THROW_ON_ERROR)['hydra:member'][0] ?? [];
            $pageUid = isset($member[HeadlessPageHandler::PLUGINS]) ? 0 : (int)($member['uid'] ?? 0);
            if ($pageUid === 0) {
                return $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found');
            }
        }

        $page = $this->pageHandler->handle(
            $request->withQueryParams([])
                ->withAttribute('tca_api.uid', $pageUid)
                ->withAttribute('tca_api.operation', 'show')
                ->withAttribute('tca_api.fields', []),
            $pages,
        );
        if ($page->getStatusCode() === 404) {
            // Without the error page headless_pages adds to its 404.
            return $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found');
        }
        if ($page->getStatusCode() !== 200) {
            return $page;
        }

        $data = json_decode((string)$page->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $response = $this->responseFactory->createResponse(200)->withHeader('Content-Type', self::CONTENT_TYPE);
        $normalizedParams = $request->getAttribute('normalizedParams');
        $origin = $normalizedParams instanceof NormalizedParams ? $normalizedParams->getRequestHost() : '';
        $response->getBody()->write(PageMarkdown::render(\is_array($data) ? $data : [], $origin));

        return $response;
    }

    /**
     * @param list<string> $operations
     */
    private function mayRead(ApiDefinition $pages, array $operations, ServerRequestInterface $request): bool
    {
        foreach ($operations as $operation) {
            if (!$this->accessController->isAllowed($pages->readRole($operation), $request, [], $pages)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<string> $operations
     */
    private static function isPublic(ApiDefinition $pages, array $operations): bool
    {
        foreach ($operations as $operation) {
            if ($pages->readRole($operation) !== AccessRole::PUBLIC) {
                return false;
            }
        }

        return true;
    }
}
