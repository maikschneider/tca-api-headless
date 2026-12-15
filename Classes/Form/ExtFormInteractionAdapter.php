<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use MaikSchneider\TcaApiHeadless\Form\Finisher\FinisherObservation;
use MaikSchneider\TcaApiHeadless\Form\Finisher\OwnershipLost;
use MaikSchneider\TcaApiHeadless\Form\Upload\FormUploads;
use MaikSchneider\TcaApiHeadless\Form\Upload\Uploads;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * The interactions with forms of EXT:form: begin, submit and resume; and the
 * preview of a page, which is none.
 *
 * A submission carries one of the actions the current page offers: next,
 * back or submit. It is validated natively; a rejected one renders the page
 * again, next and back render the page they lead to, each as the next
 * revision of the interaction. A valid submit on the last page claims the
 * interaction and runs the native finishers once. Every response is stored:
 * retries of a known attempt get it again, a submission while finishers run
 * gets "processing", and nothing ever runs twice.
 *
 * @internal
 */
final readonly class ExtFormInteractionAdapter
{
    public const POLL_AFTER_SECONDS = 2;

    public function __construct(
        private FormRuntimeFactory $formRuntimeFactory,
        private InteractionStore $store,
        private FormSupport $formSupport,
        private FrontendBase $frontendBase,
        private HashService $hashService,
        private EmbeddedContent $embeddedContent,
        private FormUploads $formUploads,
        private FormRichText $formRichText,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * A new interaction with the form of a content element, at its first page.
     *
     * @param array<string, mixed> $contentElement
     */
    public function begin(array $contentElement, ServerRequestInterface $request): InteractionResponse
    {
        $now = time();
        // TYPO3 14 names the honeypot itself and keeps the name in the form state.
        $honeypot = (new Typo3Version())->getMajorVersion() < 14 ? 'h' . bin2hex(random_bytes(8)) : '';
        $uploads = new Uploads($this->formUploads->quarantine(self::site($request)), bin2hex(random_bytes(20)));
        try {
            $form = $this->formRuntimeFactory->create($contentElement, $request, $honeypot, null, new FinisherObservation($this->formSupport), $uploads);
        } catch (UnsupportedFormConfiguration) {
            return InteractionResponse::error(501, 'unsupported_form_configuration');
        }
        $rendered = $this->render($form->runtime);
        $body = $this->active($rendered, 1, $now + InteractionStore::TTL);
        $handle = $this->store->begin([
            'form' => (int)$contentElement['uid'],
            'site' => self::site($request)->getIdentifier(),
            'language' => self::languageId($request),
            'definition' => $form->definitionHash,
            'formState' => $this->formRuntimeFactory->signState($form->runtime->getFormState() ?? throw new \LogicException('A rendered form has a state.', 1796050201)),
            'honeypot' => self::honeypot($rendered, $honeypot),
            'uploadSeed' => $uploads->seed,
            'quarantine' => (string)$uploads->quarantine,
            'httpStatus' => 200,
            'response' => $body,
        ], $now);

        return new InteractionResponse(200, self::withState($body, $handle));
    }

    /**
     * What the interaction is at: its current page, the run in progress or the
     * result of the submission. Reads only.
     *
     * @param array<string, mixed> $interaction
     */
    public function resume(array $interaction, string $handle): InteractionResponse
    {
        if (self::isExpired($interaction, time())) {
            return InteractionResponse::error(410, 'interaction_expired');
        }

        return $this->stored($interaction, $handle);
    }

    /**
     * A page of the form as the form editor previews it, by its index: no
     * interaction, nothing stored, nothing to submit.
     *
     * @param array<string, mixed> $contentElement
     */
    public function preview(array $contentElement, ServerRequestInterface $request, int $page): InteractionResponse
    {
        try {
            $runtime = $this->formRuntimeFactory->preview($contentElement, $request, $page);
        } catch (UnsupportedFormConfiguration) {
            return InteractionResponse::error(501, 'unsupported_form_configuration');
        }
        if ($runtime === null) {
            return InteractionResponse::error(404, 'page_not_found');
        }
        $rendered = $this->render($runtime);
        // Nothing is submitted: no field to send empty, also not one the definition or a variant adds.
        $rendered['definition']->honeypot = null;

        return new InteractionResponse(200, [
            'protocolVersion' => InteractionResponse::PROTOCOL_VERSION,
            'status' => 'preview',
            'pageCount' => \count($runtime->getPages()),
            'definition' => $rendered['definition'],
            'values' => $rendered['values'],
            'actions' => $rendered['actions'],
        ]);
    }

    /**
     * @param array<string, mixed> $contentElement
     * @param array<string, mixed> $interaction
     * @param array{state: string, expectedRevision: int, action: 'next'|'back'|'submit', requestId: string, values: \stdClass} $submission
     * @param array<string, UploadedFile> $parts the files of a multipart submission by the name of their part
     */
    public function submit(array $contentElement, ServerRequestInterface $request, array $interaction, array $submission, array $parts = []): InteractionResponse
    {
        $now = time();
        $handle = $submission['state'];
        $requestId = $submission['requestId'];
        $fingerprint = $this->fingerprint($interaction, $submission, $parts);
        $uid = (int)$interaction['uid'];

        if (self::isExpired($interaction, $now)) {
            return InteractionResponse::error(410, 'interaction_expired');
        }
        $attempt = $this->store->findAttempt($uid, $requestId);
        if ($attempt !== null) {
            return hash_equals((string)$attempt['fingerprint'], $fingerprint)
                ? new InteractionResponse((int)$attempt['http_status'], self::withState(self::decodeAnswer($attempt['response']), $handle))
                : InteractionResponse::error(409, 'request_id_conflict');
        }
        if ($interaction['status'] !== 'active') {
            return $this->known($interaction, $handle, $requestId, $fingerprint);
        }
        if ($submission['expectedRevision'] !== (int)$interaction['revision']) {
            return InteractionResponse::error(409, 'revision_conflict');
        }
        $current = self::decode($interaction['response']);
        if (!\in_array($submission['action'], array_column((array)($current['actions'] ?? []), 'action'), true)) {
            return InteractionResponse::error(409, 'action_not_allowed');
        }
        if ($this->store->countAttempts($uid) >= InteractionStore::MAX_ATTEMPTS) {
            return InteractionResponse::error(429, 'too_many_attempts');
        }
        if ($parts !== [] && !$this->store->reserveUploads($uid, \count($parts), (int)self::site($request)->getSettings()->get(FormUploads::MAX_FILES_SETTING, 0))) {
            // A retry of the request that used up the files meanwhile gets its answer, or learns it still runs.
            $reloaded = $this->store->find($handle);
            $taken = $reloaded === null || $reloaded['status'] !== 'active' || $this->store->findAttempt($uid, $requestId) !== null;

            return $taken ? $this->reloaded($handle, $requestId, $fingerprint) : InteractionResponse::error(413, 'too_many_uploads');
        }

        $observation = new FinisherObservation($this->formSupport);
        $uploads = new Uploads((string)$interaction['quarantine'] ?: null, (string)$interaction['upload_seed'], $parts, InteractionStore::uploads($interaction));
        try {
            $form = $this->formRuntimeFactory->create(
                $contentElement,
                $request,
                (string)$interaction['honeypot'],
                [
                    'definition' => (string)$interaction['definition'],
                    'formState' => $this->store->formState($interaction),
                    'values' => $submission['values'],
                    'fields' => $this->fields((array)($current['definition']['elements'] ?? []), (array)($current['values'] ?? []), $current['definition']['honeypot'] ?? null),
                    'page' => (int)($current['definition']['step']['position'] ?? 0),
                    'action' => $submission['action'],
                ],
                $observation,
                $uploads,
            );
        } catch (UnsupportedFormConfiguration) {
            return InteractionResponse::error(501, 'unsupported_form_configuration');
        } catch (FormDefinitionChanged) {
            return InteractionResponse::error(409, 'definition_changed');
        } catch (InvalidFormValues $exception) {
            return $exception->unknown ? InteractionResponse::error(400, 'unknown_values') : InteractionResponse::error(400, 'invalid_values');
        }

        $parameters = $form->runtime->getRequest()->getAttribute('extbase');
        if ($parameters instanceof ExtbaseRequestParameters && $parameters->getOriginalRequestMappingResults()->hasErrors()) {
            return $this->advance($form, $interaction, $handle, $requestId, $fingerprint, 422, $now);
        }
        if ($form->runtime->getCurrentPage() !== null) {
            return $this->advance($form, $interaction, $handle, $requestId, $fingerprint, 200, $now);
        }

        $owner = bin2hex(random_bytes(16));
        // The lease starts now, not when the request arrived: binding and validation take time.
        if (!$this->store->claim($uid, (int)$interaction['revision'], $requestId, $fingerprint, $owner, time())) {
            return $this->reloaded($handle, $requestId, $fingerprint);
        }
        $observation->guardWith(function (array $effects) use ($uid, $owner): void {
            if (!$this->store->heartbeat($uid, $owner, $effects, time())) {
                throw new OwnershipLost('The run no longer owns the interaction.', 1796050203);
            }
        });

        $thrown = null;
        try {
            // Moving files can take a while: each move renews the lease, none runs after it was lost.
            $this->formUploads->release($form->runtime, $uploads, function () use ($uid, $owner): void {
                if (!$this->store->heartbeat($uid, $owner, [], time())) {
                    throw new OwnershipLost('The run no longer owns the interaction.', 1796050203);
                }
            });
            $this->formRuntimeFactory->render($form->runtime);
        } catch (OwnershipLost) {
            $this->logger->warning('Form interaction {interaction} lost its run to the clean-up before the next finisher', self::logContext($interaction));

            return $this->reloaded($handle, $requestId, $fingerprint);
        } catch (\Throwable $exception) {
            $thrown = $exception;
        }
        $navigation = fn (string $url): ?string => $this->navigationTarget($url, $request);
        $content = fn (array $uids): array => array_values(array_filter($this->embeddedContent->read(array_values($uids), $contentElement, $request), static fn (?array $composed): bool => $composed !== null));
        // Each confirmation in a block of its own, like the native templates render each in an element of its own.
        $message = fn (array $messages): array => $this->formRichText->portableText(
            implode('', array_map(static fn (string $message): string => '<div>' . FormRichText::html($message, true) . '</div>', $messages)),
            FormSupport::CONTENT_MARKUP,
            $form->runtime->getRequest(),
        );
        try {
            $result = $observation->result($thrown, $navigation, $content, $message);
        } catch (\Throwable $exception) {
            // The finishers ran, composing what a confirmation shows failed: still a final result.
            $result = $observation->result($exception, $navigation, $content, $message);
        }
        $body = ['protocolVersion' => InteractionResponse::PROTOCOL_VERSION, 'status' => $result['status'], 'requestId' => $requestId] + $result['body'];
        if (!$this->store->complete($uid, $owner, $result['status'], $result['http'], $body, time())) {
            $this->logger->warning('Form interaction {interaction} lost its run to the clean-up before it completed', self::logContext($interaction));

            return $this->reloaded($handle, $requestId, $fingerprint);
        }
        if ($result['status'] === 'failed') {
            $exception = $result['exception'] ?? null;
            // Never the exception itself: its message may carry submitted values, e.g. a mail address.
            $this->logger->error('Form interaction {interaction} failed: {code}, outcome {outcome}', self::logContext($interaction) + [
                'code' => $body['code'] ?? '',
                'outcome' => $body['outcome'] ?? '',
                'exceptionClass' => $exception !== null ? $exception::class : '',
                'exceptionCode' => $exception?->getCode() ?? 0,
            ]);
        }

        return new InteractionResponse($result['http'], self::withState($body, $handle));
    }

    /**
     * Ends runs whose lease or deadline passed: failed "processing_orphaned",
     * partial if a finisher took effect before, unknown otherwise.
     */
    public function reap(int $now): int
    {
        $outcome = static fn (array $interaction): string => self::decode($interaction['effects']) !== [] ? 'partial' : 'unknown';
        $reaped = $this->store->reap($now, static fn (array $interaction): array => [
            'protocolVersion' => InteractionResponse::PROTOCOL_VERSION,
            'status' => 'failed',
            'requestId' => (string)$interaction['request_id'],
            'code' => 'processing_orphaned',
            'outcome' => $outcome($interaction),
            'retryAllowed' => false,
        ]);
        foreach ($reaped as $interaction) {
            $this->logger->warning('Form interaction {interaction} failed: processing_orphaned, outcome {outcome}', self::logContext($interaction) + [
                'code' => 'processing_orphaned',
                'outcome' => $outcome($interaction),
            ]);
        }

        return \count($reaped);
    }

    /**
     * The page the submission leads to as the next revision: the same page
     * with the errors (422), or the next or previous one (200).
     *
     * @param array<string, mixed> $interaction
     */
    private function advance(BoundForm $form, array $interaction, string $handle, string $requestId, string $fingerprint, int $httpStatus, int $now): InteractionResponse
    {
        $rendered = $this->render($form->runtime);
        $revision = (int)$interaction['revision'];
        $body = $this->active($rendered, $revision + 1, (int)$interaction['expires']);
        $advanced = $this->store->advance(
            (int)$interaction['uid'],
            $revision,
            $this->formRuntimeFactory->signState($form->runtime->getFormState() ?? throw new \LogicException('A rendered form has a state.', 1796050204)),
            self::honeypot($rendered, (string)$interaction['honeypot']),
            $this->formUploads->held($form->runtime, (string)$interaction['upload_seed']),
            $requestId,
            $fingerprint,
            $httpStatus,
            $body,
            $now,
        );

        return $advanced ? new InteractionResponse($httpStatus, self::withState($body, $handle)) : $this->reloaded($handle, $requestId, $fingerprint);
    }

    /**
     * Another request changed the interaction first: answer from its current state.
     */
    private function reloaded(string $handle, string $requestId, string $fingerprint): InteractionResponse
    {
        $interaction = $this->store->find($handle);
        if ($interaction === null) {
            // The clean-up deleted it after it expired.
            return InteractionResponse::error(410, 'interaction_expired');
        }
        $attempt = $this->store->findAttempt((int)$interaction['uid'], $requestId);
        if ($attempt !== null && hash_equals((string)$attempt['fingerprint'], $fingerprint)) {
            return new InteractionResponse((int)$attempt['http_status'], self::withState(self::decodeAnswer($attempt['response']), $handle));
        }
        if ($interaction['status'] === 'active') {
            return self::isExpired($interaction, time()) ? InteractionResponse::error(410, 'interaction_expired') : InteractionResponse::error(409, 'revision_conflict');
        }

        return $this->known($interaction, $handle, $requestId, $fingerprint);
    }

    /**
     * A submission of an interaction that is no longer active: never a second run.
     *
     * @param array<string, mixed> $interaction
     */
    private function known(array $interaction, string $handle, string $requestId, string $fingerprint): InteractionResponse
    {
        if ($interaction['request_id'] === $requestId) {
            return hash_equals((string)$interaction['fingerprint'], $fingerprint)
                ? $this->stored($interaction, $handle)
                : InteractionResponse::error(409, 'request_id_conflict');
        }
        if ($interaction['status'] === 'processing') {
            return $this->stored($interaction, $handle);
        }

        return InteractionResponse::error(409, 'interaction_terminal');
    }

    /**
     * @param array<string, mixed> $interaction
     */
    private function stored(array $interaction, string $handle): InteractionResponse
    {
        if ($interaction['status'] === 'processing') {
            return new InteractionResponse(202, [
                'protocolVersion' => InteractionResponse::PROTOCOL_VERSION,
                'status' => 'processing',
                'state' => $handle,
                'revision' => (int)$interaction['revision'],
                'requestId' => (string)$interaction['request_id'],
                'pollAfterSeconds' => self::POLL_AFTER_SECONDS,
                'processingDeadline' => gmdate('Y-m-d\TH:i:s\Z', (int)$interaction['deadline']),
            ], self::POLL_AFTER_SECONDS);
        }

        return new InteractionResponse((int)$interaction['http_status'], self::withState(self::decodeAnswer($interaction['response']), $handle));
    }

    /**
     * The rendered page with its JSON objects kept: values of numeric keys stay objects.
     *
     * @return array{definition: \stdClass, values: \stdClass, fieldErrors: list<\stdClass>, formErrors: list<\stdClass>, actions: list<\stdClass>}
     */
    private function render(FormRuntime $runtime): array
    {
        $rendered = json_decode($this->formRuntimeFactory->render($runtime), false, 64, JSON_THROW_ON_ERROR);
        if (!$rendered instanceof \stdClass) {
            throw new \LogicException('The renderer returns a JSON object.', 1796050206);
        }

        $page = (array)$rendered;
        /** @var array{definition: \stdClass, values: \stdClass, fieldErrors: list<\stdClass>, formErrors: list<\stdClass>, actions: list<\stdClass>} $page */
        return $page;
    }

    /**
     * @param array{definition: \stdClass, values: \stdClass, fieldErrors: list<\stdClass>, formErrors: list<\stdClass>, actions: list<\stdClass>} $rendered
     * @return array<string, mixed>
     */
    private function active(array $rendered, int $revision, int $expires): array
    {
        return [
            'protocolVersion' => InteractionResponse::PROTOCOL_VERSION,
            'status' => 'active',
            'revision' => $revision,
            'expiresAt' => gmdate('Y-m-d\TH:i:s\Z', $expires),
            'definition' => $rendered['definition'],
            'values' => $rendered['values'],
            'fieldErrors' => $rendered['fieldErrors'],
            'formErrors' => $rendered['formErrors'],
            'actions' => $rendered['actions'],
        ];
    }

    /**
     * The name of the honeypot the next submission is checked with: the one
     * the page rendered. TYPO3 13 keeps the name of the interaction also past
     * a page whose honeypot a variant disables, like a summary page.
     *
     * @param array{definition: \stdClass, values: \stdClass, fieldErrors: list<\stdClass>, formErrors: list<\stdClass>, actions: list<\stdClass>} $rendered
     */
    private static function honeypot(array $rendered, string $name): string
    {
        return (string)($rendered['definition']->honeypot ?? ((new Typo3Version())->getMajorVersion() < 14 ? $name : ''));
    }

    /**
     * The frontend URL of a redirect target below the site base or a language
     * base of the site; null for any other target.
     */
    private function navigationTarget(string $url, ServerRequestInterface $request): ?string
    {
        $site = self::site($request);
        $requestUri = $request->getUri();
        $bases = [$site->getBase(), ...array_map(static fn (SiteLanguage $language): UriInterface => $language->getBase(), $site->getAllLanguages())];
        foreach ($bases as $base) {
            if ($base->getHost() === '') {
                $base = $base->withHost($requestUri->getHost())->withPort($requestUri->getPort());
            }
            if ($base->getScheme() === '') {
                $base = $base->withScheme($requestUri->getScheme());
            }
            $base = rtrim((string)$base, '/');
            if ($url === $base || str_starts_with($url, $base . '/')) {
                return $this->frontendBase->move($url, $site, $requestUri);
            }
        }

        return null;
    }

    /**
     * The fields a page showed, elements with a value path, with what they
     * accept: the options shown, the value of a checkbox, a list for fields
     * of several choices, dates in their format, the files an upload field
     * holds; and its honeypot, if it showed one. A field of an element adapter
     * accepts what its adapter does.
     *
     * @param array<array-key, mixed> $elements
     * @param array<array-key, mixed> $values the values the page showed
     * @return array<string, FieldShape>
     */
    private function fields(array $elements, array $values, mixed $honeypot = null): array
    {
        $fields = [];
        foreach ($elements as $element) {
            if (!\is_array($element)) {
                continue;
            }
            $adapter = $this->formSupport->elementAdapter((string)($element['type'] ?? ''));
            if ($adapter !== null) {
                $fields[(string)$element['id']] = FieldShape::adapted($adapter, $element);
            } elseif (isset($element['valuePath'])) {
                $choices = match (true) {
                    \is_array($element['options'] ?? null) => array_values(array_map(static fn (array $option): string => (string)$option['value'], $element['options'])),
                    $element['type'] === 'Checkbox' => [(string)$element['value']],
                    default => null,
                };
                $fields[(string)$element['id']] = match (true) {
                    \in_array($element['type'], FormSupport::LISTS, true) => FieldShape::list($choices),
                    \in_array($element['type'], FormSupport::UPLOADS, true) => FieldShape::upload(
                        array_column((array)ArrayUtility::getValueByPath($values, (array)$element['valuePath']), 'id'),
                        (bool)$element['multiple'],
                        (bool)$element['allowRemoval'],
                    ),
                    $element['type'] === 'Date' => FieldShape::date(FormSupport::DATE_FORMAT, false),
                    $element['type'] === 'DatePicker' => FieldShape::date((string)$element['format'], true),
                    $element['type'] === 'AdvancedPassword' => FieldShape::confirmedPassword(),
                    default => FieldShape::string($choices),
                };
            }
            $fields += $this->fields((array)($element['children'] ?? []), $values);
        }
        if (\is_string($honeypot) && $honeypot !== '') {
            $fields[$honeypot] = FieldShape::string();
        }

        return $fields;
    }

    /**
     * fp-v3: what a retry must repeat exactly. Object keys sorted, everything
     * else (list order, strings, missing vs. empty) as sent, and every file by
     * its part with the hash of its bytes, whatever the order of the parts.
     * Keyed, as the values can hold a password.
     *
     * @param array<string, mixed> $interaction
     * @param array{expectedRevision: int, action: string, values: \stdClass} $submission
     * @param array<string, UploadedFile> $parts
     */
    private function fingerprint(array $interaction, array $submission, array $parts): string
    {
        $files = [];
        foreach ($parts as $name => $file) {
            $stream = $file->getStream();
            $stream->rewind();
            $hash = hash_init('sha256');
            while (!$stream->eof()) {
                hash_update($hash, $stream->read(65536));
            }
            $files[$name] = [
                'sha256' => hash_final($hash),
                'size' => $file->getSize(),
                'name' => $file->getClientFilename(),
                'mediaType' => $file->getClientMediaType(),
            ];
        }
        ksort($files, SORT_STRING);

        return $this->hashService->hmac(json_encode([
            'fp' => 'v3',
            'protocolVersion' => InteractionResponse::PROTOCOL_VERSION,
            'form' => (int)$interaction['form'],
            'site' => (string)$interaction['site'],
            'language' => (int)$interaction['language'],
            'expectedRevision' => $submission['expectedRevision'],
            'action' => $submission['action'],
            'values' => FormValues::canonical($submission['values']),
            'files' => (object)$files,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), self::class);
    }

    /**
     * Active interactions expire after their TTL, finished ones after the
     * retention; a run in progress ends through its owner or the reaper.
     *
     * @param array<string, mixed> $interaction
     */
    private static function isExpired(array $interaction, int $now): bool
    {
        return $interaction['status'] !== 'processing' && (int)$interaction['expires'] < $now;
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private static function withState(array $body, string $handle): array
    {
        return array_slice($body, 0, 2, true) + ['state' => $handle] + $body;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(mixed $json): array
    {
        $data = json_decode((string)$json, true, 64, JSON_THROW_ON_ERROR);

        return \is_array($data) ? $data : [];
    }

    /**
     * A stored answer as it was sent: JSON objects stay objects, even empty
     * ones or those with numeric keys.
     *
     * @return array<string, mixed>
     */
    private static function decodeAnswer(mixed $json): array
    {
        return (array)json_decode((string)$json, false, 64, JSON_THROW_ON_ERROR);
    }

    /**
     * What a log entry may say about an interaction: its database uid, the
     * form's content element, site and language. Never the handle, request
     * id, owner, fingerprint or anything submitted.
     *
     * @param array<string, mixed> $interaction
     * @return array{interaction: int, form: int, site: string, language: int}
     */
    private static function logContext(array $interaction): array
    {
        return ['interaction' => (int)$interaction['uid'], 'form' => (int)$interaction['form'], 'site' => (string)$interaction['site'], 'language' => (int)$interaction['language']];
    }

    private static function site(ServerRequestInterface $request): Site
    {
        $site = $request->getAttribute('site');

        return $site instanceof Site ? $site : throw new \LogicException('A form is served in a site only.', 1796050207);
    }

    private static function languageId(ServerRequestInterface $request): int
    {
        $language = $request->getAttribute('language');

        return $language instanceof SiteLanguage ? $language->getLanguageId() : 0;
    }
}
