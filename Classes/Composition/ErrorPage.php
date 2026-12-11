<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\OperationHandler\GetItemHandler;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\LinkHandling\Exception\UnknownLinkHandlerException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The page a site configures as content for a 404 in its errorHandling,
 * composed like the show of the page in the request language.
 *
 * As in core's Site::getErrorHandler(), the handler of the status code comes
 * first and the one of code 0 applies to every other code. Only the "Page"
 * handler with a page of the request site has content to deliver: the
 * handlers "Fluid" and "PHP" render HTML, and an external URL is no page.
 *
 * @internal
 */
final readonly class ErrorPage
{
    public const PROPERTY = 'errorPage';

    private const STATUS_CODE = 404;

    private const PAGE_HANDLER = 'Page';

    public function __construct(
        private LinkService $linkService,
        private PageDelivery $pageDelivery,
        private GetItemHandler $getItemHandler,
    ) {
    }

    /**
     * The serialized page, or null when there is none to deliver: not
     * configured, of another site, not visible to the visitor or not served
     * in the request language. Never another error page in its place.
     * Decoded to objects: empty JSON objects, like regions without content, stay objects.
     */
    public function compose(ServerRequestInterface $request, ApiDefinition $config): ?\stdClass
    {
        $site = $request->getAttribute('site');
        $pageUid = $site instanceof Site ? $this->configuredPage($site) : null;
        if ($pageUid === null || !$this->pageDelivery->isServedInRequestLanguage($pageUid, $request)) {
            return null;
        }

        $response = $this->getItemHandler->handle(
            $request
                ->withAttribute('tca_api.operation', 'show')
                ->withAttribute('tca_api.uid', $pageUid)
                ->withAttribute('tca_api.fields', []),
            $config,
        );
        if ($response->getStatusCode() !== 200) {
            return null;
        }
        $page = json_decode((string)$response->getBody(), false, 512, JSON_THROW_ON_ERROR);

        return $page instanceof \stdClass ? $page : null;
    }

    private function configuredPage(Site $site): ?int
    {
        $source = self::contentSource($site->getConfiguration()['errorHandling'] ?? []);
        if ($source === null) {
            return null;
        }

        try {
            $link = $this->linkService->resolve($source);
        } catch (UnknownLinkHandlerException) {
            return null;
        }
        $pageUid = ($link['type'] ?? null) === LinkService::TYPE_PAGE ? (int)($link['pageuid'] ?? 0) : 0;

        return $pageUid > 0 ? $pageUid : null;
    }

    /**
     * The TYPO3 link the "Page" handler for a 404 points to.
     *
     * @param array<mixed> $errorHandling the errorHandling of a site configuration
     */
    public static function contentSource(array $errorHandling): ?string
    {
        $handlers = [];
        foreach ($errorHandling as $handler) {
            if (\is_array($handler) && is_numeric($handler['errorCode'] ?? null)) {
                $handlers[(int)$handler['errorCode']] = $handler;
            }
        }
        $handler = $handlers[self::STATUS_CODE] ?? $handlers[0] ?? [];
        $source = $handler['errorContentSource'] ?? null;

        return ($handler['errorHandler'] ?? null) === self::PAGE_HANDLER && \is_string($source) && str_starts_with($source, 't3://') ? $source : null;
    }
}
