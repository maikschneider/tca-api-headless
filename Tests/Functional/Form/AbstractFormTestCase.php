<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Forms of the forms_fixture extension on site "main": the contact form
 * (tt_content 1600, page /contact) and probe forms (page /form-probes); site
 * "language-hosts" serves German on a host of its own. Mails
 * go to an mbox file; database effects are rows of tx_formsfixture_submission.
 */
abstract class AbstractFormTestCase extends AbstractApiTestCase
{
    protected const MAILBOX = '/var/www/html/var/forms-test.mbox';

    protected const SUBMISSIONS = 'tx_formsfixture_submission';

    protected const CONTACT_VALUES = ['name' => 'Jane', 'email' => 'jane@example.com', 'topic' => 'support', 'message' => 'Hello there'];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/forms_fixture',
    ];

    protected array $configurationToUseInTestInstance = [
        'MAIL' => [
            'transport' => 'mbox',
            'transport_mbox_file' => self::MAILBOX,
            'defaultMailFromAddress' => 'noreply@example.com',
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        if (is_file(self::MAILBOX)) {
            unlink(self::MAILBOX);
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_forms.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content_forms.csv');
    }

    /**
     * GET of a form: a new interaction.
     *
     * @return array<string, mixed>
     */
    protected function begin(int $uid, string $base = 'http://localhost'): array
    {
        $response = $this->request($base . '/_api/headless_forms/' . $uid);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response) + ['uid' => $uid];
    }

    /**
     * A submission of the values (plus the empty honeypot) to the interaction
     * with one of the actions of its current page.
     *
     * @param array<string, mixed> $interaction a response of the interaction, with the form's uid
     * @param array<string, mixed> $values
     * @param array<string, string> $headers
     */
    protected function submit(array $interaction, array $values, ?string $requestId = null, array $headers = [], string $base = 'http://localhost', string $action = 'submit'): ResponseInterface
    {
        $honeypot = $interaction['definition']['honeypot'] ?? null;
        if (\is_string($honeypot) && !\array_key_exists($honeypot, $values)) {
            $values[$honeypot] = '';
        }

        return $this->post([
            'protocolVersion' => 1,
            'form' => $interaction['uid'],
            'state' => $interaction['state'],
            'expectedRevision' => $interaction['revision'],
            'action' => $action,
            'requestId' => $requestId ?? bin2hex(random_bytes(8)),
            'values' => (object)$values,
        ], $headers, $base);
    }

    protected function resume(int $uid, string $state, string $base = 'http://localhost'): ResponseInterface
    {
        return $this->post(['protocolVersion' => 1, 'form' => $uid, 'state' => $state, 'intent' => 'resume'], [], $base);
    }

    /**
     * @param array<string, mixed>|string $body
     * @param array<string, string> $headers
     */
    protected function post(array|string $body, array $headers = [], string $base = 'http://localhost', ?InternalRequestContext $context = null): ResponseInterface
    {
        $stream = new Stream('php://temp', 'rw');
        $stream->write(\is_string($body) ? $body : json_encode($body, JSON_THROW_ON_ERROR));
        $stream->rewind();
        $request = (new InternalRequest($base . '/_api/headless_forms'))
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/json')
            ->withBody($stream);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $this->executeFrontendSubRequest($request, $context);
    }

    /**
     * @return list<string> subjects of the mails in the mbox file
     */
    protected function mails(): array
    {
        if (!is_file(self::MAILBOX)) {
            return [];
        }
        preg_match_all('/^Subject: (.*)$/m', (string)file_get_contents(self::MAILBOX), $matches);

        return array_map(trim(...), $matches[1]);
    }

    protected function rows(string $table): int
    {
        return (int)$this->connection($table)->count('*', $table, []);
    }

    /**
     * @return array<string, mixed>
     */
    protected function interactionRow(string $state): array
    {
        $row = $this->connection(InteractionStore::INTERACTIONS)->select(['*'], InteractionStore::INTERACTIONS, ['handle' => hash('sha256', $state)])->fetchAssociative();
        self::assertIsArray($row);

        return $row;
    }

    protected function connection(string $table): Connection
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable($table);
    }

    /**
     * Asserts a JSON response that must never be cached and returns its body.
     *
     * @return array<string, mixed>
     */
    protected function uncached(ResponseInterface $response, int $status): array
    {
        self::assertSame($status, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));

        return $this->json($response);
    }
}
