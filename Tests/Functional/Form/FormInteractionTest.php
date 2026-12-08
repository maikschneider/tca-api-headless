<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Beginning, submitting and resuming interactions with a form through the
 * real API stack: definition, native validation, native finishers, retries
 * and the request policy.
 */
final class FormInteractionTest extends AbstractFormTestCase
{
    #[Test]
    public function aFormIsServedAsTheCurrentPageOfANewInteraction(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1600');

        $data = $this->uncached($response, 200);
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame(['protocolVersion', 'status', 'state', 'revision', 'expiresAt', 'definition', 'values', 'fieldErrors', 'formErrors', 'actions'], array_keys($data));
        self::assertSame([1, 'active', 1], [$data['protocolVersion'], $data['status'], $data['revision']]);
        self::assertSame(['contact', 'Contact', ['id' => 'page-1', 'position' => 0, 'label' => 'Your request']], [$data['definition']['id'], $data['definition']['label'], $data['definition']['step']]);
        self::assertSame([
            ['id' => 'name', 'type' => 'Text', 'label' => 'Your name', 'description' => 'First and last name', 'required' => true, 'placeholder' => 'Jane Doe', 'minLength' => null, 'maxLength' => null],
            ['id' => 'email', 'type' => 'Email', 'label' => 'Email', 'description' => null, 'required' => true, 'placeholder' => null, 'minLength' => null, 'maxLength' => null],
            ['id' => 'topic', 'type' => 'SingleSelect', 'label' => 'Topic', 'description' => null, 'required' => true, 'prompt' => 'Please choose', 'options' => [['value' => 'sales', 'label' => 'Sales'], ['value' => 'support', 'label' => 'Support']]],
            ['id' => 'details', 'type' => 'Fieldset', 'label' => 'Details', 'description' => null, 'children' => [
                ['id' => 'message', 'type' => 'Textarea', 'label' => 'Message', 'description' => null, 'required' => false, 'placeholder' => null, 'minLength' => 5, 'maxLength' => 500],
            ]],
        ], $data['definition']['elements']);
        self::assertMatchesRegularExpression('/^\w{5,}$/', $data['definition']['honeypot'], 'the honeypot is no element');
        self::assertSame(['name' => null, 'email' => null, 'topic' => null, 'message' => null], $data['values']);
        self::assertSame([[], [], [['action' => 'submit', 'label' => 'Send']]], [$data['fieldErrors'], $data['formErrors'], $data['actions']]);
        self::assertSame((int)$this->interactionRow($data['state'])['expires'], strtotime($data['expiresAt']));
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function theDefinitionIsServedInTheRequestLanguage(): void
    {
        $data = $this->uncached($this->request('http://localhost/de/_api/headless_forms/1600'), 200);

        self::assertSame(['Kontakt', 'Ihre Anfrage', 'Absenden'], [$data['definition']['label'], $data['definition']['step']['label'], $data['actions'][0]['label']]);
        $elements = array_column($data['definition']['elements'], null, 'id');
        self::assertSame(['Ihr Name', 'Email'], [$elements['name']['label'], $elements['email']['label']], 'untranslated labels fall back');
        self::assertSame('Erika Mustermann', $elements['name']['placeholder']);
        self::assertSame('Bitte wählen', $elements['topic']['prompt']);
        self::assertSame([['value' => 'sales', 'label' => 'Sales'], ['value' => 'support', 'label' => 'Kundendienst']], $elements['topic']['options']);
    }

    #[Test]
    public function everyBeginIsAnInteractionOfItsOwnAndPagesCarryNone(): void
    {
        $first = $this->begin(1600);
        $second = $this->begin(1600);

        self::assertNotSame($first['state'], $second['state']);
        self::assertNotSame($this->interactionRow($first['state'])['uid'], $this->interactionRow($second['state'])['uid']);
        self::assertSame(2, $this->rows(InteractionStore::INTERACTIONS));

        $page = $this->request('http://localhost/_api/headless_pages/1600');
        self::assertSame(200, $page->getStatusCode(), (string)$page->getBody());
        self::assertSame([['uid' => 1600, 'CType' => 'form_formframework', 'header' => 'Contact form']], $this->json($page)['regions']['main']);
        self::assertSame(2, $this->rows(InteractionStore::INTERACTIONS), 'a page begins no interaction');
    }

    #[Test]
    public function beforeRenderingRunsOnceForTheFormAndEveryRenderable(): void
    {
        $data = $this->begin(1605);

        self::assertSame(['Marker [bR]', 'Probe [bR]'], [$data['definition']['label'], $data['definition']['step']['label']]);
        self::assertSame(['Name [bR]', 'Greeting [bR]'], array_column($data['definition']['elements'], 'label'));
        self::assertSame([['action' => 'submit', 'label' => 'Submit [bR]']], $data['actions'], 'the form runtime itself is rendered too');
        self::assertSame('Hello', $data['values']['greeting']);

        $german = $this->begin(1605, 'http://localhost/de');
        // TYPO3 14 translates default values in a beforeRendering listener; TYPO3 13 has none.
        self::assertSame((new Typo3Version())->getMajorVersion() >= 14 ? 'Hallo' : 'Hello', $german['values']['greeting']);
    }

    #[Test]
    public function anInvalidSubmissionIsTheNextRevisionWithoutAnyEffect(): void
    {
        $begin = $this->begin(1600);

        $data = $this->uncached($this->submit($begin, ['name' => '', 'email' => 'not-an-address', 'topic' => '', 'message' => 'Hi']), 422);

        self::assertSame(['active', $begin['state'], 2], [$data['status'], $data['state'], $data['revision']]);
        self::assertSame([['name'], ['email'], ['topic'], ['message']], array_column($data['fieldErrors'], 'path'));
        self::assertSame(['1221560718', '1221559976', '1221560718', '1428504122'], array_column($data['fieldErrors'], 'code'));
        self::assertSame('You must enter a valid email address.', $data['fieldErrors'][1]['message']);
        self::assertSame(['name' => '', 'email' => 'not-an-address', 'topic' => '', 'message' => 'Hi'], $data['values']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aFilledHoneypotRejectsTheSubmission(): void
    {
        $begin = $this->begin(1600);

        $data = $this->uncached($this->submit($begin, self::CONTACT_VALUES + [$begin['definition']['honeypot'] => 'bot']), 422);

        self::assertSame([[$begin['definition']['honeypot']]], array_column($data['fieldErrors'], 'path'));
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aValidSubmissionRunsTheNativeFinishersOnce(): void
    {
        $invalid = $this->json($this->submit($this->begin(1600), ['name' => ''] + self::CONTACT_VALUES)) + ['uid' => 1600];

        $data = $this->uncached($this->submit($invalid, self::CONTACT_VALUES, 'valid-attempt'), 200);

        self::assertSame(['protocolVersion' => 1, 'status' => 'completed', 'state' => $invalid['state'], 'requestId' => 'valid-attempt', 'completion' => [
            'message' => ['format' => 'plain', 'text' => 'Thank you for your message.'],
            'navigation' => null,
        ]], $data);
        self::assertSame(
            [['pid' => 1, 'name' => 'Jane', 'email' => 'jane@example.com', 'topic' => 'support', 'message' => 'Hello there']],
            $this->connection(self::SUBMISSIONS)->select(['pid', 'name', 'email', 'topic', 'message'], self::SUBMISSIONS)->fetchAllAssociative(),
        );
        self::assertSame(['Contact request from Jane'], $this->mails());
    }

    #[Test]
    public function theFinisherOptionsOfTheContentElementApply(): void
    {
        $this->uncached($this->submit($this->begin(1621), self::CONTACT_VALUES), 200);

        self::assertSame(['Overridden subject for Jane'], $this->mails());
    }

    #[Test]
    public function aRetryGetsTheStoredResultAndNothingRunsTwice(): void
    {
        $begin = $this->begin(1600);
        $completed = $this->uncached($this->submit($begin, self::CONTACT_VALUES, 'attempt-0001'), 200);

        self::assertSame($completed, $this->uncached($this->submit($begin, self::CONTACT_VALUES, 'attempt-0001'), 200));
        self::assertSame($completed, $this->uncached($this->resume(1600, $begin['state']), 200));
        self::assertSame('request_id_conflict', $this->uncached($this->submit($begin, ['name' => 'Joe'] + self::CONTACT_VALUES, 'attempt-0001'), 409)['code']);
        self::assertSame('interaction_terminal', $this->uncached($this->submit($begin, self::CONTACT_VALUES, 'attempt-0002'), 409)['code']);
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
        self::assertSame(['Contact request from Jane'], $this->mails());
    }

    #[Test]
    public function aRejectedAttemptIsReplayedAndAnOutdatedRevisionConflicts(): void
    {
        $begin = $this->begin(1600);
        $rejected = $this->uncached($this->submit($begin, ['name' => ''] + self::CONTACT_VALUES, 'attempt-0001'), 422);

        self::assertSame($rejected, $this->uncached($this->submit($begin, ['name' => ''] + self::CONTACT_VALUES, 'attempt-0001'), 422));
        self::assertSame(2, (int)$this->interactionRow($begin['state'])['revision'], 'the replay is no new revision');
        self::assertSame('revision_conflict', $this->uncached($this->submit($begin, self::CONTACT_VALUES, 'attempt-0002'), 409)['code']);
        self::assertSame($rejected, $this->uncached($this->resume(1600, $begin['state']), 422), 'resume reads the current page');
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function aStoredAnswerKeepsItsObjects(): void
    {
        $begin = $this->request('http://localhost/_api/headless_forms/1625');
        $body = (string)$begin->getBody();
        self::assertStringContainsString('"values":{}', $body);

        $state = $this->json($begin)['state'];
        $resumed = $this->resume(1625, $state);
        self::assertSame(200, $resumed->getStatusCode());
        self::assertSame($body, (string)$resumed->getBody());
    }

    #[Test]
    public function anExpiredInteractionIsGone(): void
    {
        $begin = $this->begin(1600);
        $this->connection(InteractionStore::INTERACTIONS)->update(InteractionStore::INTERACTIONS, ['expires' => time() - 1], ['handle' => hash('sha256', $begin['state'])]);

        self::assertSame('interaction_expired', $this->uncached($this->submit($begin, self::CONTACT_VALUES), 410)['code']);
        self::assertSame('interaction_expired', $this->uncached($this->resume(1600, $begin['state']), 410)['code']);
        self::assertSame('interaction_expired', $this->uncached($this->resume(1600, str_repeat('x', 43)), 410)['code'], 'an unknown handle');
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function anInteractionAcceptsALimitedNumberOfAttempts(): void
    {
        $begin = $this->begin(1600);
        $uid = (int)$this->interactionRow($begin['state'])['uid'];
        for ($attempt = 1; $attempt <= InteractionStore::MAX_ATTEMPTS; $attempt++) {
            $this->connection(InteractionStore::ATTEMPTS)->insert(InteractionStore::ATTEMPTS, ['interaction' => $uid, 'request_id' => 'attempt-' . $attempt, 'response' => '{}']);
        }

        self::assertSame('too_many_attempts', $this->uncached($this->submit($begin, self::CONTACT_VALUES), 429)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    /**
     * @return iterable<string, array{array<string, string>, int, string|null}>
     */
    public static function origins(): iterable
    {
        yield 'no origin' => [[], 200, null];
        yield 'the site' => [['Origin' => 'http://localhost'], 200, null];
        yield 'an allowed origin' => [['Origin' => 'http://localhost:4321', 'Sec-Fetch-Site' => 'cross-site'], 200, null];
        yield 'another origin' => [['Origin' => 'https://evil.example'], 403, 'origin_not_allowed'];
        yield 'an opaque origin' => [['Origin' => 'null'], 403, 'origin_not_allowed'];
        yield 'cross-site without origin' => [['Sec-Fetch-Site' => 'cross-site'], 403, 'origin_not_allowed'];
        yield 'a form post' => [['Content-Type' => 'application/x-www-form-urlencoded'], 415, 'unsupported_media_type'];
        yield 'plain text' => [['Content-Type' => 'text/plain'], 415, 'unsupported_media_type'];
    }

    /**
     * @param array<string, string> $headers
     */
    #[Test]
    #[DataProvider('origins')]
    public function submissionsComeFromTheSiteOrAnAllowedOriginAsJson(array $headers, int $status, ?string $code): void
    {
        $data = $this->uncached($this->submit($this->begin(1600), self::CONTACT_VALUES, null, $headers), $status);

        self::assertSame($code, $data['code'] ?? null);
        self::assertSame($status === 200 ? 1 : 0, $this->rows(self::SUBMISSIONS));
    }

    /**
     * @return iterable<string, array{\Closure(array<string, mixed>): (array<string, mixed>|string), int, string}>
     */
    public static function invalidRequests(): iterable
    {
        yield 'no JSON' => [static fn (array $body): string => '{"protocolVersion":', 400, 'invalid_json'];
        yield 'another protocol' => [static fn (array $body): array => ['protocolVersion' => 2] + $body, 400, 'invalid_request'];
        yield 'an unknown key' => [static fn (array $body): array => $body + ['currentPage' => 1], 400, 'invalid_request'];
        yield 'no revision' => [static fn (array $body): array => array_diff_key($body, ['expectedRevision' => true]), 400, 'invalid_request'];
        yield 'another action' => [static fn (array $body): array => ['action' => 'next'] + $body, 400, 'invalid_request'];
        yield 'a short request id' => [static fn (array $body): array => ['requestId' => 'short'] + $body, 400, 'invalid_request'];
        yield 'a value no string' => [static fn (array $body): array => ['values' => ['name' => ['Jane']] + $body['values']] + $body, 400, 'invalid_request'];
        yield 'an unknown value' => [static fn (array $body): array => ['values' => ['__currentPage' => '2'] + $body['values']] + $body, 400, 'unknown_values'];
        yield 'the form state as a value' => [static fn (array $body): array => ['values' => ['__state' => 'forged'] + $body['values']] + $body, 400, 'unknown_values'];
        yield 'a malformed state' => [static fn (array $body): array => ['state' => 'a b'] + $body, 400, 'invalid_request'];
        yield 'another form' => [static fn (array $body): array => ['form' => 1621] + $body, 400, 'invalid_state'];
        yield 'a missing form' => [static fn (array $body): array => ['form' => 1604] + $body, 404, 'form_not_found'];
        yield 'too large' => [static fn (array $body): array => ['values' => ['message' => str_repeat('x', 70000)] + $body['values']] + $body, 413, 'request_too_large'];
    }

    /**
     * @param \Closure(array<string, mixed>): (array<string, mixed>|string) $change
     */
    #[Test]
    #[DataProvider('invalidRequests')]
    public function anInvalidRequestIsRejectedWithoutAnyEffect(\Closure $change, int $status, string $code): void
    {
        $begin = $this->begin(1600);
        $body = [
            'protocolVersion' => 1,
            'form' => 1600,
            'state' => $begin['state'],
            'expectedRevision' => 1,
            'action' => 'submit',
            'requestId' => 'attempt-0001',
            'values' => self::CONTACT_VALUES + [$begin['definition']['honeypot'] => ''],
        ];

        self::assertSame(['protocolVersion' => 1, 'status' => 'error', 'code' => $code], $this->uncached($this->post($change($body)), $status));
        self::assertSame(1, (int)$this->interactionRow($begin['state'])['revision']);
        self::assertSame(0, $this->rows(InteractionStore::ATTEMPTS) + $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function anInteractionBelongsToItsLanguage(): void
    {
        $german = $this->begin(1600, 'http://localhost/de');

        self::assertSame('invalid_state', $this->uncached($this->submit($german, self::CONTACT_VALUES), 400)['code']);
        self::assertSame(200, $this->submit($german, self::CONTACT_VALUES, null, [], 'http://localhost/de')->getStatusCode());
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function inaccessibleForms(): iterable
    {
        yield 'a hidden form' => ['http://localhost/_api/headless_forms/1604', 1604];
        yield 'a form for members' => ['http://localhost/_api/headless_forms/1603', 1603];
        yield 'a form on a page for members' => ['http://localhost/_api/headless_forms/1602', 1602];
        yield 'a form of another site' => ['http://localhost/_api/headless_forms/1623', 1623];
        yield 'no form' => ['http://localhost/_api/headless_forms/1', 1];
        yield 'a site without forms' => ['http://other.localhost/_api/headless_forms/1623', 1623];
    }

    #[Test]
    #[DataProvider('inaccessibleForms')]
    public function aFormTheVisitorMayNotSeeIsNotFound(string $url, int $uid): void
    {
        self::assertSame(404, $this->request($url)->getStatusCode());
        self::assertSame(0, $this->rows(InteractionStore::INTERACTIONS));
    }

    #[Test]
    public function aFormIsNotFoundInALanguageThatDoesNotServeItsPage(): void
    {
        // Italian falls back to the untranslated page, unless it is hidden if not translated.
        self::assertSame(200, $this->request('http://localhost/it/_api/headless_forms/1600')->getStatusCode());

        $this->connection('pages')->update('pages', ['l18n_cfg' => 2], ['uid' => 1600]);

        self::assertSame(404, $this->request('http://localhost/it/_api/headless_forms/1600')->getStatusCode());
        self::assertSame(1, $this->rows(InteractionStore::INTERACTIONS));
    }

    #[Test]
    public function membersGetTheFormsForMembers(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $member = (new InternalRequestContext())->withFrontendUserId(1);

        foreach ([1602, 1603] as $uid) {
            $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_forms/' . $uid), $member);
            self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        }
    }

    #[Test]
    public function withoutTheFormsSettingTheResourceIsNotServed(): void
    {
        self::assertSame(404, $this->request('http://second.localhost/_api/headless_forms/1600')->getStatusCode());
        self::assertArrayNotHasKey('/_api/headless_forms', $this->openApiDocument('second')['paths']);
    }
}
