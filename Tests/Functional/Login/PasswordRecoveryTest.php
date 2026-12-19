<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Login;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Password recovery like the felogin plugin: the recovery mail with a link to
 * the reset page of the frontend, the check of the link and the new password.
 */
final class PasswordRecoveryTest extends AbstractLoginTestCase
{
    private const NEW_PASSWORD = 'New-password-2026!';

    #[Test]
    public function theRecoveryMailLinksToTheResetPageInTheRequestLanguage(): void
    {
        $response = $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane']);

        self::assertSame(202, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(['status' => 'accepted'], $this->json($response));
        $mails = $this->mails();
        self::assertCount(1, $mails);
        self::assertStringContainsString('To: "Jane Doe (jane)" <jane@example.com>', $mails[0]);
        $mailbox = (string)file_get_contents(self::MAILBOX);
        self::assertStringContainsString('From: TCA API Headless <noreply@example.com>', $mailbox);
        self::assertStringContainsString('Subject: Your new password', $mailbox);
        self::assertStringStartsWith('http://localhost/reset-password?hash=', $this->recoveryLink());
        self::assertNotSame('', $this->user(10)['felogin_forgotHash']);

        $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane@example.com'], [], 'http://localhost/de');
        self::assertCount(2, $this->mails());
        self::assertStringStartsWith('http://localhost/de/passwort-zuruecksetzen?hash=', $this->recoveryLink());
    }

    #[Test]
    public function theRecoveryMailLinksToTheResetPageOnTheFrontendBase(): void
    {
        $this->changeMainSettings(static fn (array $settings): array => array_replace_recursive($settings, ['tca_api_headless' => ['frontendBase' => 'https://www.example.com/']]));

        self::assertSame(202, $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane'])->getStatusCode());
        self::assertStringStartsWith('https://www.example.com/reset-password?hash=', $this->recoveryLink());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function identifiersWithoutMail(): iterable
    {
        yield 'unknown user' => ['nobody'];
        yield 'user outside the storage folder' => ['outsider'];
        yield 'user without email address' => ['nomail'];
        yield 'disabled user' => ['disabled'];
        yield 'email address of a user outside the storage folder' => ['outsider@example.com'];
    }

    #[Test]
    #[DataProvider('identifiersWithoutMail')]
    public function theAnswerIsTheSameWhenNoMailIsSent(string $userIdentifier): void
    {
        $response = $this->postJson('headless_password_recovery', ['userIdentifier' => $userIdentifier]);

        self::assertSame(202, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['status' => 'accepted'], $this->json($response));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aMailThatFailsToRenderAnswersLikeAnUnknownAccount(): void
    {
        $this->changeMainSettings(static fn (array $settings): array => array_replace_recursive($settings, ['felogin' => ['email' => ['templateName' => 'Missing']]]));

        $response = $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane']);

        self::assertSame(202, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['status' => 'accepted'], $this->json($response));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function theRateLimitOfFeloginStopsMailsWithoutTellingSo(): void
    {
        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $response = $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane']);
            self::assertSame(202, $response->getStatusCode());
            self::assertSame(['status' => 'accepted'], $this->json($response));
        }

        self::assertCount(5, $this->mails());
    }

    #[Test]
    public function theLinkSetsANewPasswordOnceAndEndsTheSessionsOfTheUser(): void
    {
        $this->login('jane', self::PASSWORD);
        $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane']);
        $hash = $this->recoveryHash();

        $response = $this->send(new InternalRequest('http://localhost/_api/headless_password_reset?hash=' . rawurlencode($hash)));
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertNotSame([], $this->json($response)['requirements']);

        $response = $this->postJson('headless_password_reset', ['hash' => $hash, 'password' => self::NEW_PASSWORD]);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['status' => 'changed'], $this->json($response));

        self::assertFalse($this->json($this->session())['authenticated']);
        self::assertSame('', $this->user(10)['felogin_forgotHash']);
        self::assertSame(401, $this->login('jane', self::PASSWORD)->getStatusCode());
        self::assertSame(200, $this->login('jane', self::NEW_PASSWORD)->getStatusCode());
        $response = $this->postJson('headless_password_reset', ['hash' => $hash, 'password' => self::NEW_PASSWORD . '?']);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['error' => 'invalid_hash'], $this->json($response));
    }

    #[Test]
    public function thePasswordPolicyRejectsAWeakPasswordAndKeepsTheLink(): void
    {
        $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane']);
        $hash = $this->recoveryHash();

        $response = $this->postJson('headless_password_reset', ['hash' => $hash, 'password' => 'short']);

        self::assertSame(422, $response->getStatusCode(), (string)$response->getBody());
        $body = $this->json($response);
        self::assertSame('password_rejected', $body['error']);
        self::assertNotSame([], $body['violations']);
        self::assertContainsOnly('string', $body['violations']);
        self::assertSame(200, $this->send(new InternalRequest('http://localhost/_api/headless_password_reset?hash=' . rawurlencode($hash)))->getStatusCode());
        self::assertSame(200, $this->login('jane', self::PASSWORD)->getStatusCode());
    }

    #[Test]
    public function anExpiredOrUnknownLinkIsInvalid(): void
    {
        $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane']);
        $hash = $this->recoveryHash();
        $invalid = [substr($hash, 0, -1) . (str_ends_with($hash, '0') ? '1' : '0'), 'no-hash', ''];

        foreach ($invalid as $value) {
            $response = $this->send(new InternalRequest('http://localhost/_api/headless_password_reset?hash=' . rawurlencode($value)));
            self::assertSame(400, $response->getStatusCode(), $value);
            self::assertSame(['error' => 'invalid_hash'], $this->json($response));
        }

        // felogin.forgotLinkHashValidTime defaults to 12 hours.
        $this->moveClockTo((int)explode('|', $hash)[0] + 1);
        self::assertSame(400, $this->send(new InternalRequest('http://localhost/_api/headless_password_reset?hash=' . rawurlencode($hash)))->getStatusCode());
        $response = $this->postJson('headless_password_reset', ['hash' => $hash, 'password' => self::NEW_PASSWORD]);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['error' => 'invalid_hash'], $this->json($response));
    }

    /**
     * @return iterable<string, array{string, array<array-key, mixed>|string, array<string, string>, int, string}>
     */
    public static function rejectedRequests(): iterable
    {
        yield 'recovery from another origin' => ['headless_password_recovery', ['userIdentifier' => 'jane'], ['Origin' => 'https://evil.example'], 403, 'origin_not_allowed'];
        yield 'cross-site recovery without origin' => ['headless_password_recovery', ['userIdentifier' => 'jane'], ['Sec-Fetch-Site' => 'cross-site'], 403, 'origin_not_allowed'];
        yield 'recovery with another field' => ['headless_password_recovery', ['userIdentifier' => 'jane', 'email' => 'jane@example.com'], [], 400, 'invalid_request'];
        yield 'recovery without identifier' => ['headless_password_recovery', ['userIdentifier' => ''], [], 400, 'invalid_request'];
        yield 'recovery with invalid JSON' => ['headless_password_recovery', '{"userIdentifier":', [], 400, 'invalid_json'];
        yield 'reset from another origin' => ['headless_password_reset', ['hash' => 'x', 'password' => 'y'], ['Origin' => 'https://evil.example'], 403, 'origin_not_allowed'];
        yield 'reset without password' => ['headless_password_reset', ['hash' => 'x'], [], 400, 'invalid_request'];
        yield 'reset with a list' => ['headless_password_reset', ['x', 'y'], [], 400, 'invalid_request'];
        yield 'reset with a large body' => ['headless_password_reset', ['hash' => 'x', 'password' => str_repeat('y', 5000)], [], 413, 'request_too_large'];
    }

    /**
     * @param array<array-key, mixed>|string $body
     * @param array<string, string> $headers
     */
    #[Test]
    #[DataProvider('rejectedRequests')]
    public function malformedOrForeignRequestsChangeNothing(string $resource, array|string $body, array $headers, int $status, string $error): void
    {
        $response = $this->postJson($resource, $body, $headers);

        self::assertSame($status, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(['error' => $error], $this->json($response));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aRequestThatIsNotJsonIsRejected(): void
    {
        $response = $this->send((new InternalRequest('http://localhost/_api/headless_password_recovery'))
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withParsedBody(['userIdentifier' => 'jane']));

        self::assertSame(415, $response->getStatusCode());
        self::assertSame(['error' => 'unsupported_media_type'], $this->json($response));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function withoutAResetPageRecoveryFailsForEveryIdentifier(): void
    {
        $this->changeMainSettings(static function (array $settings): array {
            unset($settings['tca_api_headless']['login']['passwordResetPage']);

            return $settings;
        });

        foreach (['jane', 'nobody'] as $userIdentifier) {
            $response = $this->postJson('headless_password_recovery', ['userIdentifier' => $userIdentifier]);
            self::assertSame(500, $response->getStatusCode());
            self::assertSame(['error' => 'incomplete_configuration'], $this->json($response));
        }
        self::assertSame([], $this->mails());
        self::assertSame('', $this->user(10)['felogin_forgotHash']);
    }

    /**
     * @return array<string, mixed>
     */
    private function user(int $uid): array
    {
        $row = $this->get(ConnectionPool::class)->getConnectionForTable('fe_users')->select(['*'], 'fe_users', ['uid' => $uid])->fetchAssociative();
        self::assertIsArray($row);

        return $row;
    }
}
