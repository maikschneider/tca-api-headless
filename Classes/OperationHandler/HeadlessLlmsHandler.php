<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Dispatcher\RequestContext;
use MaikSchneider\TcaApi\Enum\AccessRole;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApi\Security\AccessController;
use MaikSchneider\TcaApi\Serializer\HydraResponseBuilder;
use MaikSchneider\TcaApiHeadless\Composition\PageDelivery;
use MaikSchneider\TcaApiHeadless\Composition\RecordReader;
use MaikSchneider\TcaApiHeadless\Markdown\PageMarkdown;
use MaikSchneider\TcaApiHeadless\Markdown\PortableTextMarkdown;
use MaikSchneider\TcaApiHeadless\PageTitle\PageTitle;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use MaikSchneider\TcaApiHeadless\Sitemap\SitemapReader;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The llms.txt (llmstxt.org) of the request site in the request language: the
 * website title, the description of the root page, the pages of the pages
 * sitemap (one selection for both) with their descriptions, and links to the
 * API. With full=1 every page is followed by its Markdown, as
 * headless_markdown writes it (llms-full.txt).
 *
 * The full text never answers more than headless_markdown: a site that
 * doesn't serve it, or a request that may not read it, gets its error.
 *
 * @internal
 */
final readonly class HeadlessLlmsHandler implements OperationHandlerInterface
{
    public const RESOURCE = 'headless_llms';

    public function __construct(
        private SitemapReader $sitemapReader,
        private RecordReader $recordReader,
        private PageDelivery $pageDelivery,
        private HeadlessMarkdownHandler $markdownHandler,
        private FrontendBase $frontendBase,
        private ApiRegistry $apiRegistry,
        private AccessController $accessController,
        private HydraResponseBuilder $hydraResponseBuilder,
        private ResponseFactoryInterface $responseFactory,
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
        $full = $request->getQueryParams()['full'] ?? null;
        if ($full !== null && $full !== '1') {
            return $this->hydraResponseBuilder->buildError(400, 'The query parameter "full" can only be "1".', 'Bad Request');
        }
        $context = new RequestContext($site->getSettings(), $request);
        $fullText = $this->fullText($context, $request);
        if ($full !== null && !$fullText instanceof ApiDefinition) {
            return $fullText === 404
                ? $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found')
                : $this->hydraResponseBuilder->buildError(403, 'Access Denied', 'Access Denied');
        }
        $markdown = $full !== null ? $fullText : null;

        $blocks = [$this->head($config, $request, $site, $language), '## Pages'];
        $entries = [];
        foreach ($this->sitemapReader->pageRecords($config, $request, $site, $language) as [$page, $url]) {
            $title = PageMarkdown::line((string)($page['title'] ?? ''));
            if ($markdown === null) {
                $description = PageMarkdown::line(PageMarkdown::summary($page));
                $entries[] = '- [' . $title . '](' . PortableTextMarkdown::url($url['loc']) . ')' . ($description !== '' ? ': ' . $description : '');
                continue;
            }
            $pageMarkdown = $this->markdownHandler->handle(
                $request->withQueryParams([])
                    ->withAttribute('tca_api.uid', (int)$page['uid'])
                    ->withAttribute('tca_api.operation', 'show'),
                $markdown,
            );
            if ($pageMarkdown->getStatusCode() !== 200) {
                return $pageMarkdown;
            }
            $blocks[] = '### [' . $title . '](' . PortableTextMarkdown::url($url['loc']) . ')';
            $blocks[] = rtrim((string)$pageMarkdown->getBody(), "\n");
        }
        if ($entries !== []) {
            $blocks[] = implode("\n", $entries);
        }
        $links = $this->apiLinks($context, $request, $fullText instanceof ApiDefinition);
        if ($links !== []) {
            $blocks[] = '## API';
            $blocks[] = implode("\n", $links);
        }

        $response = $this->responseFactory->createResponse(200)->withHeader('Content-Type', HeadlessMarkdownHandler::CONTENT_TYPE);
        $response->getBody()->write(implode("\n\n", $blocks) . "\n");

        return $response;
    }

    /**
     * The website title as heading, else the title of the root page, else the
     * base of the language; the description of the root page as block quote.
     */
    private function head(ApiDefinition $config, ServerRequestInterface $request, Site $site, SiteLanguage $language): string
    {
        $rootUid = $site->getRootPageId();
        $root = $this->pageDelivery->isServedInRequestLanguage($rootUid, $request)
            ? ($this->recordReader->readByUid($config, [$rootUid], $request, true)[0][0] ?? [])
            : [];
        $title = PageMarkdown::line(PageTitle::websiteTitle($site, $language))
            ?: PageMarkdown::line((string)($root['title'] ?? ''))
            ?: PageMarkdown::line($this->frontendBase->languageBase($site, $language, $request));
        $summary = PageMarkdown::summary($root);

        return '# ' . $title . ($summary !== '' ? "\n\n" . PageMarkdown::quote($summary) : '');
    }

    /**
     * The OpenAPI document, where the request may read it, and the resources
     * the site serves that help to read the site, on the request host below
     * the API prefix of the request.
     *
     * @return list<string>
     */
    private function apiLinks(RequestContext $context, ServerRequestInterface $request, bool $readsFullText): array
    {
        $normalizedParams = $request->getAttribute('normalizedParams');
        $origin = $normalizedParams instanceof NormalizedParams ? $normalizedParams->getRequestHost() : '';
        $api = $origin . rtrim((string)$request->getAttribute('tca_api.request_prefix', $context->prefix), '/');
        $link = static fn (string $label, string $path, string $description): string => '- [' . $label . '](' . PortableTextMarkdown::url($api . $path) . '): ' . $description;

        $links = [];
        $openApiRole = AccessRole::tryFrom((string)$context->settings->get('tca_api.openApiExposed', 'PUBLIC'));
        if ($openApiRole !== null && $this->accessController->isAllowed($openApiRole, $request)) {
            $links[] = $link('OpenAPI document', '/openapi.json', 'the contract of every resource of this API');
        }
        if ($this->served(HeadlessSitemapHandler::RESOURCE, $context) !== null) {
            $links[] = $link('Pages sitemap', '/' . HeadlessSitemapHandler::RESOURCE . '?sitemap=' . SitemapReader::PAGES, 'the URLs of these pages as JSON');
        }
        if ($readsFullText) {
            $links[] = $link('Full text', '/' . self::RESOURCE . '?full=1', 'this list with the Markdown of every page');
        }
        if ($this->served(HeadlessSearchHandler::RESOURCE, $context) !== null) {
            $links[] = $link('Search', '/' . HeadlessSearchHandler::RESOURCE, 'search the pages by the query parameter q');
        }

        return $links;
    }

    /**
     * The definition of headless_markdown when the request may read the
     * Markdown of the pages, else the status that denies it: 404 when the
     * site doesn't serve headless_markdown or headless_pages, 403 when the
     * request may not show them, by role or by the scopes of its credential.
     *
     * @return ApiDefinition|403|404
     */
    private function fullText(RequestContext $context, ServerRequestInterface $request): ApiDefinition|int
    {
        $markdown = $this->served(HeadlessMarkdownHandler::RESOURCE, $context);
        $pages = $this->served(HeadlessPageHandler::LOOKUP_RESOURCE, $context);
        if ($markdown === null || $pages === null) {
            return 404;
        }
        foreach ([$markdown, $pages] as $definition) {
            if (!$this->accessController->isAllowed($definition->readRole('show'), $request, [], $definition)
                || !$this->accessController->isOperationInScope($request, $definition->resourceName, 'show')
            ) {
                return 403;
            }
        }

        return $markdown;
    }

    private function served(string $resourceName, RequestContext $context): ?ApiDefinition
    {
        $definition = $this->apiRegistry->get($resourceName);

        return $definition !== null && $context->isDefinitionEnabled($definition) && $context->isResourceAllowed($definition->resourceName) ? $definition : null;
    }
}
