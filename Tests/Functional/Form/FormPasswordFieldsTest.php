<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use MaikSchneider\TcaApiHeadless\Form\StateCipher;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LogLevel;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\CMS\Form\Service\PlaceholderPropertyPathResolver;

/**
 * Password and AdvancedPassword fields of the account form (tt_content 1658,
 * a password on the first page, a PIN on the second) and of a form whose
 * finisher fails (1659) or answers request placeholders (1660). The
 * finishers get the plain values; no answer, log, stored attempt or readable
 * column ever holds them.
 */
final class FormPasswordFieldsTest extends AbstractFormTestCase
{
    private const PASSWORD = 'Corr3ct-Horse-Battery';

    private const PIN = 'S3cr3t-P1n!';

    private const LOG = '/var/www/html/var/log/forms-password-test.log';

    protected const NATIVE_TYPOSCRIPT = 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form-passwords.typoscript';

    /** @var list<string> every answer of the API */
    private array $bodies = [];

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['LOG']['writerConfiguration'][LogLevel::DEBUG][FileWriter::class]['logFile'] = self::LOG;
        parent::setUp();
        // Emptied, not deleted: the writer keeps its file open across tests.
        file_put_contents(self::LOG, '');
    }

    #[Test]
    public function theFieldsAreTypedElementsWithoutValue(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1658');
        $data = $this->uncached($response, 200);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);

        self::assertSame([
            ['id' => 'name', 'type' => 'Text', 'label' => 'Name', 'description' => null, 'required' => true, 'valuePath' => ['name'], 'placeholder' => null, 'minLength' => null, 'maxLength' => null],
            ['id' => 'password', 'type' => 'AdvancedPassword', 'label' => 'Password', 'description' => null, 'required' => true, 'valuePath' => ['password'], 'placeholder' => 'At least 8 characters', 'minLength' => 8, 'maxLength' => 64, 'confirmationLabel' => 'Repeat password'],
        ], $data['definition']['elements']);
        self::assertSame(['name' => null, 'password' => null], $data['values']);
    }

    #[Test]
    public function passwordsReachTheFinishersAcrossStepsWithoutBeingEchoedOrStoredReadably(): void
    {
        $begun = $this->begin(1658);
        $mismatch = $this->answer($this->submit($begun, ['name' => 'Jane', 'password' => ['password' => self::PASSWORD, 'confirmation' => self::PASSWORD . 'x']], action: 'next'), 422);
        self::assertSame([['path' => ['password'], 'code' => '1556283177']], array_map(static fn (array $error): array => ['path' => $error['path'], 'code' => $error['code']], $mismatch['fieldErrors']));
        self::assertSame(['name' => 'Jane', 'password' => null], $mismatch['values']);
        $short = $this->answer($this->submit($mismatch + ['uid' => 1658], ['name' => 'Jane', 'password' => ['password' => 'short', 'confirmation' => 'short']], action: 'next'), 422);
        self::assertSame([['password'], '1428504122'], [$short['fieldErrors'][0]['path'], $short['fieldErrors'][0]['code']]);

        $pinPageResponse = $this->submit($short + ['uid' => 1658], ['name' => 'Jane', 'password' => ['password' => self::PASSWORD, 'confirmation' => self::PASSWORD]], 'account-step-1', action: 'next');
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $pinPageResponse);
        $pinPage = $this->answer($pinPageResponse, 200);
        $this->assertStoredEncrypted($pinPage['state'], self::PASSWORD);
        self::assertSame('step-pin', $pinPage['definition']['step']['id']);
        self::assertSame([['id' => 'pin', 'type' => 'Password', 'label' => 'PIN', 'description' => null, 'required' => true, 'valuePath' => ['pin'], 'placeholder' => null, 'minLength' => 8, 'maxLength' => null]], $pinPage['definition']['elements']);
        self::assertSame(['pin' => null], $pinPage['values']);
        self::assertSame($pinPage, $this->answer($this->submit($short + ['uid' => 1658], ['name' => 'Jane', 'password' => ['password' => self::PASSWORD, 'confirmation' => self::PASSWORD]], 'account-step-1', action: 'next'), 200), 'a retry gets the stored answer');
        self::assertSame($pinPage, $this->answer($this->resume(1658, $pinPage['state']), 200));

        $wrongPin = $this->answer($this->submit($pinPage + ['uid' => 1658], ['pin' => 'short']), 422);
        self::assertSame(['pin' => null], $wrongPin['values']);
        $completed = $this->answer($this->submit($wrongPin + ['uid' => 1658], ['pin' => self::PIN], 'account-step-3'), 200);
        // Cores with PlaceholderPropertyPathResolver no longer resolve the request: the placeholder stays.
        $unresolved = class_exists(PlaceholderPropertyPathResolver::class) ? '{request.arguments.pin}' : '';
        self::assertSame('Account created for Jane.' . $unresolved, self::plain($completed['completion']['message']));
        self::assertSame($completed, $this->answer($this->submit($wrongPin + ['uid' => 1658], ['pin' => self::PIN], 'account-step-3'), 200), 'a replay of the completion');

        $row = $this->connection(self::SUBMISSIONS)->select(['name', 'topic', 'message'], self::SUBMISSIONS, [])->fetchAssociative();
        self::assertIsArray($row);
        self::assertSame(['Jane', self::PIN, self::PASSWORD], [$row['name'], $row['topic'], $row['message']], 'the finisher after the confirmation gets the plain values, the password of the first page too');
        self::assertSame('', $this->interactionRow($pinPage['state'])['form_state'], 'gone after completion');
        $this->assertNoSecretOutsideTheFinisher();
    }

    #[Test]
    public function aPasswordIsNeitherEchoedOnTheWayBackNorKeptWhenLeftOut(): void
    {
        $pinPage = $this->answer($this->submit($this->begin(1658), ['name' => 'Jane', 'password' => ['password' => self::PASSWORD, 'confirmation' => self::PASSWORD]], action: 'next'), 200);
        $back = $this->answer($this->submit($pinPage + ['uid' => 1658], ['pin' => self::PIN], action: 'back'), 200);
        self::assertSame(['name' => 'Jane', 'password' => null], $back['values']);

        // Like an empty password input: no value, so the required password must be sent again.
        $leftOut = $this->answer($this->submit($back + ['uid' => 1658], ['name' => 'Jane'], action: 'next'), 422);
        self::assertSame([['password'], '1221560718'], [$leftOut['fieldErrors'][0]['path'], $leftOut['fieldErrors'][0]['code']]);
        $this->assertNoSecretOutsideTheFinisher();
    }

    #[Test]
    public function valuesOfAnotherShapeAreRejected(): void
    {
        $begun = $this->begin(1658);
        foreach ([
            self::PASSWORD,
            ['password' => self::PASSWORD],
            ['password' => self::PASSWORD, 'confirmation' => self::PASSWORD, 'hint' => ''],
            ['password' => self::PASSWORD, 'confirmation' => 1],
            [self::PASSWORD, self::PASSWORD],
        ] as $password) {
            self::assertSame('invalid_values', $this->answer($this->submit($begun, ['name' => 'Jane', 'password' => $password], action: 'next'), 400)['code'], json_encode($password, JSON_THROW_ON_ERROR));
        }
        $pinPage = $this->answer($this->submit($begun, ['name' => 'Jane', 'password' => ['password' => self::PASSWORD, 'confirmation' => self::PASSWORD]], action: 'next'), 200);
        self::assertSame('invalid_values', $this->answer($this->submit($pinPage + ['uid' => 1658], ['pin' => ['password' => self::PIN, 'confirmation' => self::PIN]]), 400)['code']);
        $this->assertNoSecretOutsideTheFinisher();
    }

    #[Test]
    public function theConfirmationIsValidatedNatively(): void
    {
        $api = $this->answer($this->submit($this->begin(1658), ['name' => 'Jane', 'password' => ['password' => self::PASSWORD, 'confirmation' => 'Other-Password-1']], action: 'next'), 422);
        $native = $this->nativeSubmit('probe-passwords-1658', ['name' => 'Jane', 'password][password' => self::PASSWORD, 'password][confirmation' => 'Other-Password-1']);

        self::assertStringContainsString($api['fieldErrors'][0]['message'], (string)$native->document->textContent);
        self::assertSame([], self::nodes($native, '//input[@name="tx_form_formframework[probe-passwords-1658][pin]"]'), 'the frontend stays on the page too');
        // TYPO3 13 fills a password input in again, TYPO3 14 does not.
        self::assertSame((new Typo3Version())->getMajorVersion() >= 14 ? '' : self::PASSWORD, self::element($native, '//input[@name="tx_form_formframework[probe-passwords-1658][password][password]"]')->getAttribute('value'));
        self::assertNull($api['values']['password']);
    }

    #[Test]
    public function theFingerprintOfARetryIsKeyed(): void
    {
        $begun = $this->begin(1658);
        $values = ['name' => 'Jane', 'password' => ['password' => self::PASSWORD, 'confirmation' => self::PASSWORD]];
        $pinPage = $this->answer($this->submit($begun, $values, 'keyed-attempt', action: 'next'), 200);

        // Every request of a functional test boots TYPO3 again, with this file too.
        $additional = Environment::getConfigPath() . '/system/additional.php';
        file_put_contents($additional, "<?php\n\$GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] .= '-other';\n");
        try {
            self::assertSame('request_id_conflict', $this->answer($this->submit($begun, $values, 'keyed-attempt', action: 'next'), 409)['code'], 'the same submission has another fingerprint under another key');
        } finally {
            unlink($additional);
        }
        self::assertSame($pinPage, $this->answer($this->submit($begun, $values, 'keyed-attempt', action: 'next'), 200));
    }

    #[Test]
    public function theBodyOfTheApiRequestIsOutOfReachOfPlaceholders(): void
    {
        if ((new Typo3Version())->getMajorVersion() < 14) {
            self::markTestSkipped('TYPO3 13 throws on a placeholder that resolves to an object.');
        }

        $completed = $this->answer($this->submit($this->begin(1660), ['pin' => self::PIN]), 200);

        // Cores with PlaceholderPropertyPathResolver no longer resolve the request at all.
        $expected = class_exists(PlaceholderPropertyPathResolver::class)
            ? 'Body:{request.body}|{request.attributes.currentContentObject.request.body}|{request.parsedBody.payload}'
            : 'Body:||{request.parsedBody.payload}';
        self::assertSame($expected, self::plain($completed['completion']['message']));
        $multipart = $this->answer($this->submitMultipart($this->begin(1660), ['pin' => self::PIN], []), 200);
        self::assertSame($expected, self::plain($multipart['completion']['message']), 'nor is the payload of a multipart request');
        $this->assertNoSecretOutsideTheFinisher();
    }

    #[Test]
    public function aFailedRunKeepsNoPassword(): void
    {
        $begun = $this->begin(1659);

        $failed = $this->answer($this->submit($begun, ['pin' => self::PIN]), 500);

        self::assertSame(['finisher_error', 'partial'], [$failed['code'], $failed['outcome']]);
        self::assertSame(self::PIN, $this->connection(self::SUBMISSIONS)->select(['message'], self::SUBMISSIONS, [])->fetchOne(), 'the finisher before the failing one got the plain PIN');
        self::assertSame('', $this->interactionRow($begun['state'])['form_state']);
        $this->answer($this->resume(1659, $begun['state']), 500);
        $this->assertNoSecretOutsideTheFinisher();
    }

    #[Test]
    public function theCleanUpDeletesAnExpiredInteractionWithItsPassword(): void
    {
        $pinPage = $this->answer($this->submit($this->begin(1658), ['name' => 'Jane', 'password' => ['password' => self::PASSWORD, 'confirmation' => self::PASSWORD]], action: 'next'), 200);
        $this->assertStoredEncrypted($pinPage['state'], self::PASSWORD);
        $this->connection(InteractionStore::INTERACTIONS)->update(InteractionStore::INTERACTIONS, ['expires' => time() - 1], ['handle' => hash('sha256', $pinPage['state'])]);

        self::assertSame(1, $this->cleanUp());

        self::assertSame(0, $this->rows(InteractionStore::INTERACTIONS) + $this->rows(InteractionStore::ATTEMPTS));
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(ResponseInterface $response, int $status): array
    {
        $data = $this->uncached($response, $status);
        $this->bodies[] = (string)$response->getBody();

        return $data;
    }

    /**
     * The form state column holds the signed state encrypted for its
     * interaction only, and the state holds the secret.
     */
    private function assertStoredEncrypted(string $handle, string $secret): void
    {
        $row = $this->interactionRow($handle);
        $stored = (string)$row['form_state'];
        $envelope = json_decode(StringUtility::base64urlDecode($stored) ?: '', true);
        self::assertIsArray($envelope);
        self::assertSame(['nonce', 'cipher'], array_keys($envelope));

        $signed = (new StateCipher())->decrypt($stored, (int)$row['uid']);
        // The HMAC the native form appends: SHA3-256 on TYPO3 14, SHA-1 before.
        $serialized = (string)base64_decode(substr($signed, 0, (new Typo3Version())->getMajorVersion() >= 14 ? -64 : -40), true);
        self::assertStringContainsString($secret, $serialized);
        $movable = true;
        try {
            (new StateCipher())->decrypt($stored, (int)$row['uid'] + 1);
        } catch (\Exception) {
            $movable = false;
        }
        self::assertFalse($movable, 'a state decrypts for its own interaction only');
    }

    /**
     * Neither an answer, a log entry, a stored answer or attempt nor any
     * column of an interaction holds a password in plain text.
     */
    private function assertNoSecretOutsideTheFinisher(): void
    {
        self::assertNotSame([], $this->bodies);
        // The writer works: whatever the requests logged would be in the file.
        $this->get(LogManager::class)->getLogger(self::class)->debug('Checked for secrets.');
        $stored = [];
        foreach ([InteractionStore::INTERACTIONS, InteractionStore::ATTEMPTS] as $table) {
            foreach ($this->connection($table)->select(['*'], $table)->fetchAllAssociative() as $row) {
                $stored[] = implode("\n", array_map(strval(...), $row));
            }
        }
        self::assertFileExists(self::LOG);
        self::assertStringContainsString('Checked for secrets.', (string)file_get_contents(self::LOG));
        foreach ([...$this->bodies, ...$stored, (string)file_get_contents(self::LOG)] as $text) {
            foreach ([self::PASSWORD, self::PIN, base64_encode(self::PASSWORD)] as $secret) {
                self::assertStringNotContainsString($secret, $text);
            }
        }
    }
}
