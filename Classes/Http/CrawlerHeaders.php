<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Http;

use MaikSchneider\TcaApi\Dispatcher\RequestContext;
use MaikSchneider\TcaApi\Enum\AccessRole;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessLlmsHandler;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * Keeps the answers of the add-on's resources out of search indexes and
 * links the contract (OpenAPI) and the llms.txt of the site, on the request
 * host below the API prefix of the request.
 *
 * @internal
 */
final readonly class CrawlerHeaders implements MiddlewareInterface
{
    public function __construct(
        private ApiRegistry $apiRegistry,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        $site = $request->getAttribute('site');
        $prefix = HeadlessApiPath::prefix($request);
        if (!$site instanceof Site || $prefix === null || !str_starts_with($request->getUri()->getPath(), $prefix . '/headless_')) {
            return $response;
        }

        $response = $response->withHeader('X-Robots-Tag', 'noindex, nofollow');
        foreach ($this->links($request, $site, $prefix) as $link) {
            $response = $response->withAddedHeader('Link', $link);
        }

        return $response;
    }

    /**
     * @return list<string>
     */
    private function links(ServerRequestInterface $request, Site $site, string $prefix): array
    {
        $context = new RequestContext($site->getSettings(), $request);
        $normalizedParams = $request->getAttribute('normalizedParams');
        $api = ($normalizedParams instanceof NormalizedParams ? $normalizedParams->getRequestHost() : '') . $prefix;

        $links = [];
        if (!in_array(AccessRole::tryFrom((string)$context->settings->get('tca_api.openApiExposed', 'PUBLIC')), [null, AccessRole::DISABLED], true)) {
            $links[] = '<' . $api . '/openapi.json>; rel="service-desc"; type="application/json"';
        }
        $llms = $this->apiRegistry->get(HeadlessLlmsHandler::RESOURCE);
        if ($llms !== null && $context->isDefinitionEnabled($llms) && $context->isResourceAllowed($llms->resourceName)) {
            $links[] = '<' . $api . '/' . HeadlessLlmsHandler::RESOURCE . '>; rel="describedby"; type="text/markdown"';
        }

        return $links;
    }
}
