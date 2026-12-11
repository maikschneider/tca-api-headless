<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Login;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * Login of site "main": felogin's storage folder is page 8000 with user jane
 * (uid 10, password "correct-password"); outsider (11) has the same password
 * outside the folder, nomail (12) no email address, disabled (13) is disabled.
 * Requests carry the cookies of earlier responses like a browser.
 */
abstract class AbstractLoginTestCase extends AbstractApiTestCase
{
    protected const PASSWORD = 'correct-password';

    protected const MAILBOX = '/var/www/html/var/login-test.mbox';

    protected array $configurationToUseInTestInstance = [
        'MAIL' => [
            'transport' => 'mbox',
            'transport_mbox_file' => self::MAILBOX,
        ],
    ];

    // Copied in setUp() instead, to change the settings of the site in a test.
    protected array $pathsToLinkInTestInstance = [];

    /** @var array<string, string> */
    protected array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        // Site configurations and rate limits of earlier tests are cached.
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->get(CacheManager::class)->getCache('ratelimiter')->flush();
        if (is_file(self::MAILBOX)) {
            unlink(self::MAILBOX);
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_login.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users_login.csv');
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    protected function changeMainSettings(callable $change): void
    {
        $path = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        file_put_contents($path, Yaml::dump($change(Yaml::parseFile($path)), 4));
        // The site configuration of an earlier request is cached.
        $this->get(CacheManager::class)->getCache('core')->flush();
    }

    /**
     * GET of the session.
     */
    protected function session(string $base = 'http://localhost'): ResponseInterface
    {
        return $this->send((new InternalRequest($base . '/_api/headless_session')));
    }

    /**
     * POST of the felogin form fields to the session, with a login token of a new GET unless given.
     *
     * @param array<string, string> $fields
     */
    protected function login(string $username, string $password, ?string $token = null, array $fields = []): ResponseInterface
    {
        $token ??= $this->json($this->session())['loginToken'];
        self::assertIsString($token);

        return $this->postForm(['logintype' => 'login', 'user' => $username, 'pass' => $password, '__RequestToken' => $token] + $fields);
    }

    protected function logout(): ResponseInterface
    {
        return $this->postForm(['logintype' => 'logout']);
    }

    /**
     * @param array<string, string> $fields
     */
    protected function postForm(array $fields, string $contentType = 'application/x-www-form-urlencoded'): ResponseInterface
    {
        $request = (new InternalRequest('http://localhost/_api/headless_session'))
            ->withMethod('POST')
            ->withHeader('Content-Type', $contentType)
            ->withParsedBody($fields);

        return $this->send($request);
    }

    /**
     * @param array<string, mixed>|string $body
     * @param array<string, string> $headers
     */
    protected function postJson(string $resource, array|string $body, array $headers = [], string $base = 'http://localhost'): ResponseInterface
    {
        $stream = new Stream('php://temp', 'rw');
        $stream->write(\is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR));
        $stream->rewind();
        $request = (new InternalRequest($base . '/_api/' . $resource))
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($stream);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $this->send($request);
    }

    /**
     * Sends the request with the cookies of earlier responses and keeps the cookies of its response.
     */
    protected function send(InternalRequest $request): ResponseInterface
    {
        $response = $this->executeFrontendSubRequest($request->withCookieParams($this->cookies));
        foreach ($response->getHeader('Set-Cookie') as $cookie) {
            [$name, $value] = explode('=', explode(';', $cookie)[0], 2) + [1 => ''];
            $expired = preg_match('/expires=([^;]+)/i', $cookie, $matches) === 1 && strtotime($matches[1]) < time();
            if ($value === '' || $value === 'deleted' || $expired) {
                unset($this->cookies[$name]);
            } else {
                $this->cookies[$name] = urldecode($value);
            }
        }

        return $response;
    }

    /**
     * @return list<string> the mails in the mbox file, quoted-printable decoded
     */
    protected function mails(): array
    {
        if (!is_file(self::MAILBOX)) {
            return [];
        }
        $mails = preg_split('/^(?=To: )/m', quoted_printable_decode((string)file_get_contents(self::MAILBOX))) ?: [];

        return array_values(array_filter($mails, static fn (string $mail): bool => str_starts_with($mail, 'To: ')));
    }

    /**
     * The recovery link of the last mail.
     */
    protected function recoveryLink(): string
    {
        $mails = $this->mails();
        self::assertNotSame([], $mails, 'No mail was sent.');
        $mail = (string)end($mails);
        if (preg_match('#https?://[^\s"<>]+\?hash=[0-9]{10}%7C[0-9a-f]+#', $mail, $matches) !== 1) {
            self::fail('The mail has no recovery link: ' . $mail);
        }

        return $matches[0];
    }

    protected function recoveryHash(): string
    {
        parse_str((string)parse_url($this->recoveryLink(), PHP_URL_QUERY), $query);
        self::assertIsString($query['hash'] ?? null);

        return $query['hash'];
    }
}
