<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use MaikSchneider\TcaApiHeadless\Form\Finisher\FinisherObservation;
use MaikSchneider\TcaApiHeadless\Form\Finisher\OwnershipLost;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;

/**
 * The interactions with forms of EXT:form: begin, submit and resume.
 *
 * A submission is validated natively; a rejected one renders the page again
 * as the next revision of the interaction. A valid one claims the interaction
 * and runs the native finishers once. Every response is stored: retries of a
 * known attempt get it again, a submission while finishers run gets
 * "processing", and nothing ever runs twice.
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
        try {
            $form = $this->formRuntimeFactory->create($contentElement, $request, $honeypot, null, new FinisherObservation($this->formSupport));
        } catch (UnsupportedFormConfiguration) {
            return InteractionResponse::error(501, 'unsupported_form_configuration');
        }
        $rendered = $this->render($form);
        $body = $this->active($rendered, 1, $now + InteractionStore::TTL);
        $handle = $this->store->begin([
            'form' => (int)$contentElement['uid'],
            'site' => self::site($request)->getIdentifier(),
            'language' => self::languageId($request),
            'definition' => $form->definitionHash,
            'formState' => $this->formRuntimeFactory->signState($form->runtime->getFormState() ?? throw new \LogicException('A rendered form has a state.', 1796050201)),
            'honeypot' => (string)($rendered['definition']['honeypot'] ?? ''),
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
     * @param array<string, mixed> $contentElement
     * @param array<string, mixed> $interaction
     * @param array{state: string, expectedRevision: int, requestId: string, values: array<string, string>} $submission
     */
    public function submit(array $contentElement, ServerRequestInterface $request, array $interaction, array $submission): InteractionResponse
    {
        $now = time();
        $handle = $submission['state'];
        $requestId = $submission['requestId'];
        $fingerprint = self::fingerprint($interaction, $submission);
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
        if ($this->store->countAttempts($uid) >= InteractionStore::MAX_ATTEMPTS) {
            return InteractionResponse::error(429, 'too_many_attempts');
        }
        if (self::hasInternalNames($submission['values'])) {
            return InteractionResponse::error(400, 'unknown_values');
        }

        $observation = new FinisherObservation($this->formSupport);
        try {
            $form = $this->formRuntimeFactory->create(
                $contentElement,
                $request,
                (string)$interaction['honeypot'],
                ['formState' => (string)$interaction['form_state'], 'values' => $submission['values']],
                $observation,
            );
        } catch (UnsupportedFormConfiguration) {
            return InteractionResponse::error(501, 'unsupported_form_configuration');
        }
        if (!hash_equals((string)$interaction['definition'], $form->definitionHash)) {
            return InteractionResponse::error(409, 'definition_changed');
        }
        if (array_diff(array_keys($submission['values']), [...$form->fields, (string)$interaction['honeypot']]) !== []) {
            return InteractionResponse::error(400, 'unknown_values');
        }

        $parameters = $form->runtime->getRequest()->getAttribute('extbase');
        if ($parameters instanceof ExtbaseRequestParameters && $parameters->getOriginalRequestMappingResults()->hasErrors()) {
            return $this->reject($form, $interaction, $handle, $requestId, $fingerprint, $now);
        }
        if ($form->runtime->getCurrentPage() !== null) {
            throw new \LogicException('A valid submission of a single page form is past its page.', 1796050202);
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
            $this->formRuntimeFactory->render($form->runtime);
        } catch (OwnershipLost) {
            return $this->reloaded($handle, $requestId, $fingerprint);
        } catch (\Throwable $exception) {
            $thrown = $exception;
        }
        $result = $observation->result(
            $thrown,
            $form->runtime->getFormDefinition()->getFinishers(),
            fn (string $url): ?string => $this->navigationTarget($url, $request),
        );
        $body = ['protocolVersion' => InteractionResponse::PROTOCOL_VERSION, 'status' => $result['status'], 'requestId' => $requestId] + $result['body'];
        if (!$this->store->complete($uid, $owner, $result['status'], $result['http'], $body, time())) {
            return $this->reloaded($handle, $requestId, $fingerprint);
        }

        return new InteractionResponse($result['http'], self::withState($body, $handle));
    }

    /**
     * Ends runs whose lease or deadline passed: failed "processing_orphaned",
     * partial if a finisher took effect before, unknown otherwise.
     */
    public function reap(int $now): int
    {
        return $this->store->reap($now, static fn (array $interaction): array => [
            'protocolVersion' => InteractionResponse::PROTOCOL_VERSION,
            'status' => 'failed',
            'requestId' => (string)$interaction['request_id'],
            'code' => 'processing_orphaned',
            'outcome' => self::decode($interaction['effects']) !== [] ? 'partial' : 'unknown',
            'retryAllowed' => false,
        ]);
    }

    /**
     * The page again with the errors, as the next revision.
     *
     * @param array<string, mixed> $interaction
     */
    private function reject(BoundForm $form, array $interaction, string $handle, string $requestId, string $fingerprint, int $now): InteractionResponse
    {
        $rendered = $this->render($form);
        $revision = (int)$interaction['revision'];
        $body = $this->active($rendered, $revision + 1, (int)$interaction['expires']);
        $advanced = $this->store->advance(
            (int)$interaction['uid'],
            $revision,
            $this->formRuntimeFactory->signState($form->runtime->getFormState() ?? throw new \LogicException('A rendered form has a state.', 1796050204)),
            (string)($rendered['definition']['honeypot'] ?? ''),
            $requestId,
            $fingerprint,
            422,
            $body,
            $now,
        );

        return $advanced ? new InteractionResponse(422, self::withState($body, $handle)) : $this->reloaded($handle, $requestId, $fingerprint);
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
     * @return array{definition: array<string, mixed>, values: array<string, mixed>, fieldErrors: list<array<string, mixed>>, submitLabel: string}
     */
    private function render(BoundForm $form): array
    {
        $rendered = json_decode($this->formRuntimeFactory->render($form->runtime), true, 64, JSON_THROW_ON_ERROR);
        if (!\is_array($rendered)) {
            throw new \LogicException('The renderer returns a JSON object.', 1796050206);
        }

        /** @var array{definition: array<string, mixed>, values: array<string, mixed>, fieldErrors: list<array<string, mixed>>, submitLabel: string} $rendered */
        return $rendered;
    }

    /**
     * @param array{definition: array<string, mixed>, values: array<string, mixed>, fieldErrors: list<array<string, mixed>>, submitLabel: string} $rendered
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
            'values' => (object)$rendered['values'],
            'fieldErrors' => $rendered['fieldErrors'],
            'formErrors' => [],
            'actions' => [['action' => 'submit', 'label' => $rendered['submitLabel']]],
        ];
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
     * fp-v1: what a retry must repeat exactly. Object keys sorted, everything
     * else (list order, strings, missing vs. empty) as sent.
     *
     * @param array<string, mixed> $interaction
     * @param array{expectedRevision: int, values: array<string, string>} $submission
     */
    private static function fingerprint(array $interaction, array $submission): string
    {
        $values = $submission['values'];
        ksort($values, SORT_STRING);

        return hash('sha256', json_encode([
            'fp' => 'v1',
            'protocolVersion' => InteractionResponse::PROTOCOL_VERSION,
            'form' => (int)$interaction['form'],
            'site' => (string)$interaction['site'],
            'language' => (int)$interaction['language'],
            'expectedRevision' => $submission['expectedRevision'],
            'action' => 'submit',
            'values' => (object)$values,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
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
     * Names of EXT:form's own arguments (form state, page, session) are never values.
     *
     * @param array<string, string> $values
     */
    private static function hasInternalNames(array $values): bool
    {
        foreach (array_keys($values) as $name) {
            if (str_starts_with((string)$name, '__')) {
                return true;
            }
        }

        return false;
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
