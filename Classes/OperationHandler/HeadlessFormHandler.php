<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApi\Serializer\HydraResponseBuilder;
use MaikSchneider\TcaApiHeadless\Composition\PageAccess;
use MaikSchneider\TcaApiHeadless\Composition\PageDelivery;
use MaikSchneider\TcaApiHeadless\Composition\RecordReader;
use MaikSchneider\TcaApiHeadless\Form\ExtFormInteractionAdapter;
use MaikSchneider\TcaApiHeadless\Form\InteractionResponse;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The form resource: GET of a form content element begins an interaction,
 * the collection POST submits or resumes one. Nothing is created in
 * tt_content.
 *
 * A form is served like the content element in the frontend: visible, in the
 * request language, to the user's groups and on a page the visitor may see.
 * Submissions are JSON only and come from the site's own origin, its frontend
 * base or an allowed origin. No response is ever cached.
 *
 * @internal
 */
final readonly class HeadlessFormHandler implements OperationHandlerInterface
{
    public const RESOURCE = 'headless_forms';

    public const ALLOWED_ORIGINS_SETTING = 'tca_api_headless.forms.allowedOrigins';

    /** Bytes a submission may have at most. */
    public const MAX_BODY_SIZE = 65536;

    private const REQUEST_ID_PATTERN = '/^[A-Za-z0-9._:-]{8,128}$/';

    public function __construct(
        private ExtFormInteractionAdapter $adapter,
        private InteractionStore $store,
        private RecordReader $recordReader,
        private PageDelivery $pageDelivery,
        private PageAccess $pageAccess,
        private FrontendBase $frontendBase,
        private HydraResponseBuilder $hydraResponseBuilder,
        private ResponseFactoryInterface $responseFactory,
    ) {
    }

    public function supports(ServerRequestInterface $request, string $operation, ApiDefinition $config): bool
    {
        return $config->resourceName === self::RESOURCE && \in_array($operation, ['show', 'create'], true);
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function handle(ServerRequestInterface $request, ApiDefinition $config): ResponseInterface
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site || $site->getSettings()->get('tca_api_headless.enabled', true) !== true) {
            return $this->notFound();
        }

        if ($request->getAttribute('tca_api.operation') === 'show') {
            $contentElement = $this->contentElement((int)$request->getAttribute('tca_api.uid'), $request, $config);

            return $contentElement === null ? $this->notFound() : $this->respond($this->adapter->begin($contentElement, $request));
        }

        return $this->respond($this->interact($request, $config, $site));
    }

    private function interact(ServerRequestInterface $request, ApiDefinition $config, Site $site): InteractionResponse
    {
        if (strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0])) !== 'application/json') {
            return InteractionResponse::error(415, 'unsupported_media_type');
        }
        if (!$this->isAllowedOrigin($request, $site)) {
            return InteractionResponse::error(403, 'origin_not_allowed');
        }
        $json = (string)$request->getBody();
        if (\strlen($json) > self::MAX_BODY_SIZE) {
            return InteractionResponse::error(413, 'request_too_large');
        }
        try {
            $body = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return InteractionResponse::error(400, 'invalid_json');
        }
        $resume = \is_array($body) && ($body['intent'] ?? null) === 'resume';
        if (!\is_array($body) || !($resume ? self::isResume($body) : self::isSubmission($body))) {
            return InteractionResponse::error(400, 'invalid_request');
        }

        $contentElement = $this->contentElement($body['form'], $request, $config);
        if ($contentElement === null) {
            return InteractionResponse::error(404, 'form_not_found');
        }
        $interaction = $this->store->find($body['state']);
        if ($interaction === null) {
            return InteractionResponse::error(410, 'interaction_expired');
        }
        $language = $request->getAttribute('language');
        if ((int)$interaction['form'] !== $body['form']
            || $interaction['site'] !== $site->getIdentifier()
            || (int)$interaction['language'] !== ($language instanceof SiteLanguage ? $language->getLanguageId() : 0)
        ) {
            return InteractionResponse::error(400, 'invalid_state');
        }

        if ($resume) {
            return $this->adapter->resume($interaction, $body['state']);
        }

        /** @var array{state: string, expectedRevision: int, requestId: string, values: array<string, string>} $body */
        return $this->adapter->submit($contentElement, $request, $interaction, $body);
    }

    /**
     * The form content element as the frontend shows it to the visitor, or null.
     *
     * @return array<string, mixed>|null
     */
    private function contentElement(int $uid, ServerRequestInterface $request, ApiDefinition $config): ?array
    {
        $row = $this->recordReader->readByUid($config, [$uid], $request, true)[0][0] ?? null;
        if ($row === null) {
            return null;
        }
        $pageUid = (int)$row['pid'];
        $language = $request->getAttribute('language');
        $languageId = $language instanceof SiteLanguage ? $language->getLanguageId() : 0;

        return $this->pageDelivery->isServedInRequestLanguage($pageUid, $request) && $this->pageAccess->filter([$pageUid], $languageId) !== [] ? $row : null;
    }

    /**
     * A browser submission comes from the site's own origin, the origin of its
     * frontend base or an allowed origin. Without an Origin header a
     * cross-site request is rejected; other clients send neither.
     */
    private function isAllowedOrigin(ServerRequestInterface $request, Site $site): bool
    {
        $origin = $request->getHeaderLine('Origin');
        if ($origin === '') {
            return strtolower($request->getHeaderLine('Sec-Fetch-Site')) !== 'cross-site';
        }
        $uri = $request->getUri();
        $allowed = [
            $uri->getScheme() . '://' . $uri->getAuthority(),
            $this->frontendBase->origin($site),
            ...array_map(static fn (mixed $value): string => rtrim((string)$value, '/'), (array)$site->getSettings()->get(self::ALLOWED_ORIGINS_SETTING, [])),
        ];

        return $origin !== 'null' && \in_array($origin, $allowed, true);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private static function isResume(array $body): bool
    {
        return self::hasKeys($body, ['protocolVersion', 'form', 'state', 'intent'])
            && ($body['protocolVersion'] ?? null) === InteractionResponse::PROTOCOL_VERSION
            && \is_int($body['form'] ?? null)
            && self::isHandle($body['state'] ?? null);
    }

    /**
     * @param array<array-key, mixed> $body
     */
    private static function isSubmission(array $body): bool
    {
        if (!self::hasKeys($body, ['protocolVersion', 'form', 'state', 'expectedRevision', 'action', 'requestId', 'values'])
            || ($body['protocolVersion'] ?? null) !== InteractionResponse::PROTOCOL_VERSION
            || !\is_int($body['form'] ?? null)
            || !self::isHandle($body['state'] ?? null)
            || !\is_int($body['expectedRevision'] ?? null)
            || ($body['action'] ?? null) !== 'submit'
            || !\is_string($body['requestId'] ?? null)
            || preg_match(self::REQUEST_ID_PATTERN, $body['requestId']) !== 1
            || !\is_array($body['values'] ?? null)
            || \count($body['values']) > 100
        ) {
            return false;
        }
        foreach ($body['values'] as $value) {
            if (!\is_string($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<array-key, mixed> $body
     * @param list<string> $keys
     */
    private static function hasKeys(array $body, array $keys): bool
    {
        $actual = array_map(strval(...), array_keys($body));
        sort($actual);
        sort($keys);

        return $actual === $keys;
    }

    private static function isHandle(mixed $state): bool
    {
        return \is_string($state) && preg_match('/^[A-Za-z0-9_-]{16,128}$/', $state) === 1;
    }

    private function respond(InteractionResponse $interaction): ResponseInterface
    {
        $response = $this->responseFactory->createResponse($interaction->status)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
        if ($interaction->retryAfter !== null) {
            $response = $response->withHeader('Retry-After', (string)$interaction->retryAfter);
        }
        $response->getBody()->write(json_encode($interaction->body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $response;
    }

    private function notFound(): ResponseInterface
    {
        return $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found')->withHeader('Cache-Control', 'no-store');
    }
}
