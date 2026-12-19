<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Dispatcher\RequestDispatcher;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApi\Serializer\HydraResponseBuilder;
use MaikSchneider\TcaApiHeadless\Composition\PageAccess;
use MaikSchneider\TcaApiHeadless\Composition\PageDelivery;
use MaikSchneider\TcaApiHeadless\Composition\RecordReader;
use MaikSchneider\TcaApiHeadless\Form\ExtFormInteractionAdapter;
use MaikSchneider\TcaApiHeadless\Form\FormValues;
use MaikSchneider\TcaApiHeadless\Form\InteractionResponse;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use MaikSchneider\TcaApiHeadless\Form\Upload\FormUploads;
use MaikSchneider\TcaApiHeadless\Routing\RequestOrigin;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The form resource: GET of a form content element begins an interaction,
 * the collection POST submits or resumes one. Nothing is created in
 * tt_content. A preview GET renders a page of the form instead, by its
 * index (query parameter "page"), and begins nothing.
 *
 * A form is served like the content element in the frontend: visible, in the
 * request language, to the user's groups and on a page the visitor may see.
 * Submissions are JSON, or multipart with the JSON as part "payload" and the
 * files of upload fields as parts of their own, and come from the site's own
 * origin, its frontend base or an allowed origin. No response is ever cached.
 *
 * @internal
 */
final readonly class HeadlessFormHandler implements OperationHandlerInterface
{
    public const RESOURCE = 'headless_forms';

    public const ALLOWED_ORIGINS_SETTING = 'tca_api_headless.forms.allowedOrigins';

    /** Bytes a submission may have at most. */
    public const MAX_BODY_SIZE = 65536;

    public const ACTIONS = ['next', 'back', 'submit'];

    private const REQUEST_ID_PATTERN = '/^[A-Za-z0-9._:-]{8,128}$/';

    /** The index of the page a preview shows. */
    private const PAGE_PATTERN = '/^(0|[1-9][0-9]{0,3})\z/';

    /** The name of a file part of a multipart submission. */
    public const PART_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    public function __construct(
        private ExtFormInteractionAdapter $adapter,
        private InteractionStore $store,
        private RecordReader $recordReader,
        private PageDelivery $pageDelivery,
        private PageAccess $pageAccess,
        private RequestOrigin $requestOrigin,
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
            if ($contentElement === null) {
                return $this->notFound();
            }
            if ($request->getAttribute(RequestDispatcher::PREVIEW_ATTRIBUTE) !== true) {
                return $this->respond($this->adapter->begin($contentElement, $request));
            }
            $page = $request->getQueryParams()['page'] ?? '0';
            if (!\is_string($page) || preg_match(self::PAGE_PATTERN, $page) !== 1) {
                return $this->respond(InteractionResponse::error(400, 'invalid_request'));
            }

            return $this->respond($this->adapter->preview($contentElement, $request, (int)$page));
        }

        return $this->respond($this->interact($request, $config, $site));
    }

    private function interact(ServerRequestInterface $request, ApiDefinition $config, Site $site): InteractionResponse
    {
        $mediaType = strtolower(trim(explode(';', $request->getHeaderLine('Content-Type'))[0]));
        if ($mediaType !== 'application/json' && $mediaType !== 'multipart/form-data') {
            return InteractionResponse::error(415, 'unsupported_media_type');
        }
        if (!$this->requestOrigin->isAllowed($request, $site, (array)$site->getSettings()->get(self::ALLOWED_ORIGINS_SETTING, []))) {
            return InteractionResponse::error(403, 'origin_not_allowed');
        }
        $parts = [];
        if ($mediaType === 'multipart/form-data') {
            $fields = $request->getParsedBody();
            if (!\is_array($fields) || array_keys($fields) !== ['payload'] || !\is_string($fields['payload'])) {
                return InteractionResponse::error(400, 'invalid_request');
            }
            $json = $fields['payload'];
            $maxFileSize = (int)$site->getSettings()->get(FormUploads::MAX_FILE_SIZE_SETTING, 0);
            foreach ($request->getUploadedFiles() as $name => $file) {
                if (!$file instanceof UploadedFile || preg_match(self::PART_PATTERN, (string)$name) !== 1) {
                    return InteractionResponse::error(400, 'invalid_request');
                }
                if (\in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file->getSize() > $maxFileSize) {
                    return InteractionResponse::error(413, 'upload_too_large');
                }
                if ($file->getError() !== UPLOAD_ERR_OK) {
                    return InteractionResponse::error(400, 'invalid_request');
                }
                // EXT:form needs a file name; names and media types become part of the fingerprint of a retry, as JSON.
                $fileName = $file->getClientFilename();
                if ($fileName === null || $fileName === '' || !mb_check_encoding($fileName, 'UTF-8') || !mb_check_encoding((string)$file->getClientMediaType(), 'UTF-8')) {
                    return InteractionResponse::error(400, 'invalid_request');
                }
                $parts[(string)$name] = $file;
            }
        } else {
            $json = (string)$request->getBody();
        }
        if (\strlen($json) > self::MAX_BODY_SIZE) {
            return InteractionResponse::error(413, 'request_too_large');
        }
        try {
            // Objects stay objects: values of numeric keys are no lists.
            $decoded = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return InteractionResponse::error(400, 'invalid_json');
        }
        $body = $decoded instanceof \stdClass ? get_object_vars($decoded) : null;
        $resume = \is_array($body) && ($body['intent'] ?? null) === 'resume';
        if (!\is_array($body) || !($resume ? self::isResume($body) && $parts === [] : self::isSubmission($body))) {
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

        /** @var array{state: string, expectedRevision: int, action: 'next'|'back'|'submit', requestId: string, values: \stdClass} $body */
        return $this->adapter->submit($contentElement, $request, $interaction, $body, $parts);
    }

    /**
     * The form content element as the frontend shows it to the visitor, or null.
     *
     * @return array<string, mixed>|null
     */
    private function contentElement(int $uid, ServerRequestInterface $request, ApiDefinition $config): ?array
    {
        $language = $request->getAttribute('language');
        $languageId = $language instanceof SiteLanguage ? $language->getLanguageId() : 0;
        $row = $this->recordReader->readByUid($config, [$uid], $request, true)[0][0] ?? null;
        // A page in free mode lists the content of its language as it is, by its own uid.
        if ($row === null && $language instanceof SiteLanguage && $language->getFallbackType() === 'free') {
            $row = $this->recordReader->readByUid($config, [$uid], $request, false)[0][0] ?? null;
            $row = (int)($row['sys_language_uid'] ?? 0) === $languageId ? $row : null;
        }
        if ($row === null) {
            return null;
        }
        $pageUid = (int)$row['pid'];

        return $this->pageDelivery->isServedInRequestLanguage($pageUid, $request) && $this->pageAccess->filter([$pageUid], $languageId) !== [] ? $row : null;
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
            || !\in_array($body['action'] ?? null, self::ACTIONS, true)
            || !\is_string($body['requestId'] ?? null)
            || preg_match(self::REQUEST_ID_PATTERN, $body['requestId']) !== 1
        ) {
            return false;
        }

        return FormValues::isBounded($body['values'] ?? null);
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
