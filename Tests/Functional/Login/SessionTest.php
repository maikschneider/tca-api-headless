<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Login;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Login and logout through core's frontend user authentication, with the
 * session cookie and the nonce cookie of the login token kept between
 * requests like a browser keeps them.
 */
final class SessionTest extends AbstractLoginTestCase
{
    #[Test]
    public function anAnonymousSessionCarriesALoginTokenAndIsNeverCached(): void
    {
        $response = $this->session();

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertFalse($response->hasHeader('X-TCA-API-Cache'));
        $session = $this->json($response);
        self::assertFalse($session['authenticated']);
        self::assertNull($session['user']);
        self::assertIsString($session['loginToken']);
        // The token is signed with a nonce that only this browser has.
        self::assertNotSame([], array_filter(array_keys($this->cookies), static fn (string $name): bool => str_starts_with($name, 'typo3nonce_')));
        self::assertArrayNotHasKey('fe_typo_user', $this->cookies);
    }

    #[Test]
    public function aLoginStartsASessionThatLaterRequestsShare(): void
    {
        $response = $this->login('jane', self::PASSWORD);

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        $expected = ['authenticated' => true, 'user' => ['uid' => 10, 'username' => 'jane', 'name' => 'Jane Doe'], 'loginToken' => null];
        self::assertSame($expected, $this->json($response));
        self::assertArrayHasKey('fe_typo_user', $this->cookies);
        self::assertSame($expected, $this->json($this->session()));
    }

    #[Test]
    public function theSessionOpensWhatTheUsersGroupsMaySee(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_access.csv');
        $members = new InternalRequest('http://localhost/_api/headless_pages?path=/access/members');
        $uids = fn (): array => array_column((array)$this->json($this->send($members))['hydra:member'], 'uid');

        self::assertSame([], $uids());
        $this->login('jane', self::PASSWORD);
        self::assertSame([401], $uids());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function failedLogins(): iterable
    {
        yield 'wrong password' => ['jane', 'wrong-password'];
        yield 'unknown user' => ['nobody', self::PASSWORD];
        yield 'user outside the storage folder' => ['outsider', self::PASSWORD];
        yield 'disabled user' => ['disabled', self::PASSWORD];
        yield 'empty password' => ['jane', ''];
    }

    #[Test]
    #[DataProvider('failedLogins')]
    public function aFailedLoginLooksTheSameWhetherOrNotTheAccountExists(string $username, string $password): void
    {
        $response = $this->login($username, $password);

        self::assertSame(401, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        $session = $this->json($response);
        self::assertIsString($session['loginToken']);
        unset($session['loginToken']);
        self::assertSame(['authenticated' => false, 'user' => null, 'error' => 'login_failed'], $session);
        self::assertArrayNotHasKey('fe_typo_user', $this->cookies);
    }

    #[Test]
    public function aLoginNeedsAFreshTokenOfThisBrowser(): void
    {
        $token = $this->json($this->session())['loginToken'];
        self::assertIsString($token);

        self::assertSame(401, $this->login('jane', self::PASSWORD, '')->getStatusCode());
        $this->login('jane', 'wrong-password', $token);
        // A token counts for one login attempt.
        self::assertSame(401, $this->login('jane', self::PASSWORD, $token)->getStatusCode());

        $token = $this->json($this->session())['loginToken'];
        self::assertIsString($token);
        $this->cookies = array_filter($this->cookies, static fn (string $name): bool => !str_starts_with($name, 'typo3nonce_'), ARRAY_FILTER_USE_KEY);
        // Without the nonce cookie, another browser cannot use the token.
        self::assertSame(401, $this->login('jane', self::PASSWORD, $token)->getStatusCode());
    }

    #[Test]
    public function aLoginTokenOnlyFindsUsersOfTheStorageFolderOfItsSite(): void
    {
        $this->changeMainSettings(static fn (array $settings): array => array_replace_recursive($settings, ['felogin' => ['pid' => '1']]));

        self::assertSame(401, $this->login('jane', self::PASSWORD)->getStatusCode());
        self::assertSame(200, $this->login('outsider', self::PASSWORD)->getStatusCode());
    }

    #[Test]
    public function aLogoutEndsTheSession(): void
    {
        $this->login('jane', self::PASSWORD);
        $sessionCookie = $this->cookies['fe_typo_user'];

        $response = $this->logout();

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $session = $this->json($response);
        self::assertFalse($session['authenticated']);
        self::assertNull($session['user']);
        self::assertIsString($session['loginToken']);
        self::assertArrayNotHasKey('fe_typo_user', $this->cookies);
        self::assertSame(0, $this->get(ConnectionPool::class)->getConnectionForTable('fe_sessions')->count('*', 'fe_sessions', ['ses_userid' => 10]));
        // The old cookie opens no session.
        $this->cookies['fe_typo_user'] = $sessionCookie;
        self::assertFalse($this->json($this->session())['authenticated']);
    }

    #[Test]
    public function aPostNeedsTheFormFieldsOfTheLoginForm(): void
    {
        $response = $this->postJson('headless_session', ['logintype' => 'login', 'user' => 'jane', 'pass' => self::PASSWORD]);
        self::assertSame(415, $response->getStatusCode());
        self::assertSame(['error' => 'unsupported_media_type'], $this->json($response));

        $response = $this->postForm(['user' => 'jane']);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['error' => 'invalid_request'], $this->json($response));
    }

    #[Test]
    public function aSiteWithoutTheSettingHasNoLogin(): void
    {
        $this->changeMainSettings(static fn (array $settings): array => array_replace_recursive($settings, ['tca_api_headless' => ['login' => ['enabled' => false]]]));

        $paths = $this->openApiDocument('main')['paths'];
        foreach (['headless_session', 'headless_password_recovery', 'headless_password_reset'] as $resource) {
            self::assertSame(404, $this->send(new InternalRequest('http://localhost/_api/' . $resource))->getStatusCode(), $resource);
            self::assertArrayNotHasKey('/_api/' . $resource, $paths);
        }
    }
}
