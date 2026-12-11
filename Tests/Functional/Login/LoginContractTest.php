<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Login;

use JsonSchema\Constraints\Constraint;
use JsonSchema\Validator;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Every answer of the login resources is the one the OpenAPI document
 * declares for its operation and status.
 */
final class LoginContractTest extends AbstractLoginTestCase
{
    /** @var array<string, mixed> */
    private array $document;

    protected function setUp(): void
    {
        parent::setUp();
        $this->document = $this->openApiDocument('main');
    }

    #[Test]
    public function theDocumentDescribesTheOperationsInsteadOfFrontendUserRecords(): void
    {
        $paths = $this->document['paths'];
        self::assertSame(['get', 'post'], array_keys(array_intersect_key($paths['/_api/headless_session'], ['get' => 1, 'post' => 1])));
        self::assertArrayHasKey('application/x-www-form-urlencoded', $paths['/_api/headless_session']['post']['requestBody']['content']);
        self::assertSame(['text/html'], array_keys($paths['/_api/headless_session']['post']['responses']['403']['content']));
        self::assertArrayHasKey('application/json', $paths['/_api/headless_password_recovery']['post']['requestBody']['content']);
        self::assertArrayNotHasKey('get', $paths['/_api/headless_password_recovery']);
        self::assertSame('hash', $paths['/_api/headless_password_reset']['get']['parameters'][0]['name']);
        self::assertArrayNotHasKey('/_api/headless_session/{uid}', $paths);
        foreach (['HeadlessSession', 'HeadlessPasswordRecovery', 'HeadlessPasswordReset'] as $prefix) {
            self::assertArrayNotHasKey($prefix . 'Read', $this->document['components']['schemas']);
            self::assertArrayNotHasKey($prefix . 'Collection', $this->document['components']['schemas']);
        }
        self::assertArrayHasKey('HeadlessSessionSession', $this->document['components']['schemas']);
        self::assertSame(['authenticated', 'user', 'loginToken'], $this->document['components']['schemas']['HeadlessSessionSession']['required']);
    }

    #[Test]
    public function theSessionAnswersMatchTheDocument(): void
    {
        $this->assertDeclared('/_api/headless_session', 'get', $this->session());
        $this->assertDeclared('/_api/headless_session', 'post', $this->login('jane', 'wrong-password'));
        $this->assertDeclared('/_api/headless_session', 'post', $this->login('jane', self::PASSWORD));
        $this->assertDeclared('/_api/headless_session', 'get', $this->session());
        $this->assertDeclared('/_api/headless_session', 'post', $this->logout());
        $this->assertDeclared('/_api/headless_session', 'post', $this->postForm([]));
        $this->assertDeclared('/_api/headless_session', 'post', $this->postJson('headless_session', ['logintype' => 'logout']));
    }

    #[Test]
    public function thePasswordAnswersMatchTheDocument(): void
    {
        $this->assertDeclared('/_api/headless_password_recovery', 'post', $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane']));
        $this->assertDeclared('/_api/headless_password_recovery', 'post', $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane'], ['Origin' => 'https://evil.example']));
        $hash = $this->recoveryHash();

        $check = fn (string $hash): ResponseInterface => $this->send(new InternalRequest('http://localhost/_api/headless_password_reset?hash=' . rawurlencode($hash)));
        $this->assertDeclared('/_api/headless_password_reset', 'get', $check($hash));
        $this->assertDeclared('/_api/headless_password_reset', 'get', $check('no-hash'));
        $this->assertDeclared('/_api/headless_password_reset', 'post', $this->postJson('headless_password_reset', ['hash' => $hash, 'password' => 'short']));
        $this->assertDeclared('/_api/headless_password_reset', 'post', $this->postJson('headless_password_reset', ['hash' => $hash, 'password' => 'New-password-2026!']));
        $this->assertDeclared('/_api/headless_password_reset', 'post', $this->postJson('headless_password_reset', ['hash' => $hash, 'password' => 'New-password-2026!']));
    }

    #[Test]
    public function theAnswersOfASiteWithoutHeadlessDeliveryMatchTheDocument(): void
    {
        $this->changeMainSettings(static fn (array $settings): array => array_replace_recursive($settings, ['tca_api_headless' => ['enabled' => false]]));
        $this->document = $this->openApiDocument('main');

        $this->assertDeclared('/_api/headless_session', 'get', $this->session());
        $this->assertDeclared('/_api/headless_session', 'post', $this->logout());
        $this->assertDeclared('/_api/headless_password_recovery', 'post', $this->postJson('headless_password_recovery', ['userIdentifier' => 'jane']));
        $this->assertDeclared('/_api/headless_password_reset', 'get', $this->send(new InternalRequest('http://localhost/_api/headless_password_reset?hash=x')));
        $this->assertDeclared('/_api/headless_password_reset', 'post', $this->postJson('headless_password_reset', ['hash' => 'x', 'password' => 'y']));
    }

    #[Test]
    public function everyCodeTheHandlersAnswerWithIsDocumented(): void
    {
        $codes = static function (string $handler): array {
            preg_match_all("/error\\(\\d+, '([a-z_]+)'\\)/", (string)file_get_contents(__DIR__ . '/../../../Classes/OperationHandler/' . $handler . '.php'), $matches);

            return array_values(array_unique($matches[1]));
        };
        $schemas = $this->document['components']['schemas'];

        self::assertEqualsCanonicalizing($codes('HeadlessSessionHandler'), $schemas['HeadlessSessionError']['properties']['error']['enum']);
        self::assertEqualsCanonicalizing($codes('HeadlessPasswordHandler'), $schemas['HeadlessPasswordRecoveryError']['properties']['error']['enum']);
        self::assertSame($schemas['HeadlessPasswordRecoveryError'], $schemas['HeadlessPasswordResetError']);
    }

    private function assertDeclared(string $path, string $method, ResponseInterface $response): void
    {
        $status = (string)$response->getStatusCode();
        $declared = $this->document['paths'][$path][$method]['responses'][$status]['content']['application/json']['schema'] ?? null;
        self::assertIsArray($declared, $method . ' ' . $path . ' does not declare ' . $status . ': ' . $response->getBody());
        $root = json_decode((string)json_encode($declared + ['components' => $this->document['components']]));
        $body = json_decode((string)$response->getBody());

        $validator = new Validator();
        $validator->validate($body, $root, Constraint::CHECK_MODE_NORMAL);
        self::assertTrue($validator->isValid(), $method . ' ' . $path . ' ' . $status . ': ' . json_encode($validator->getErrors()));
    }
}
