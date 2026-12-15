<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Command\CleanUpFormInteractionsCommand;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Http\UploadedFile;
use TYPO3\CMS\Core\Information\Typo3Version;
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

    /** The TypoScript of the frontend page that renders the probe forms. */
    protected const NATIVE_TYPOSCRIPT = 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form.typoscript';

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
     * A submission as multipart request: the payload and the files by part
     * name, each [file name, content, media type the client claims].
     *
     * @param array<string, mixed> $interaction a response of the interaction, with the form's uid
     * @param array<string, mixed> $values
     * @param array<string, array{string, string, string}> $files
     */
    protected function submitMultipart(array $interaction, array $values, array $files, ?string $requestId = null, string $action = 'submit'): ResponseInterface
    {
        $honeypot = $interaction['definition']['honeypot'] ?? null;
        if (\is_string($honeypot) && !\array_key_exists($honeypot, $values)) {
            $values[$honeypot] = '';
        }
        $uploaded = [];
        foreach ($files as $part => [$name, $content, $mediaType]) {
            $path = (string)tempnam(Environment::getVarPath(), 'upload');
            file_put_contents($path, $content);
            $uploaded[$part] = new UploadedFile($path, \strlen($content), UPLOAD_ERR_OK, $name, $mediaType);
        }
        $request = (new InternalRequest('http://localhost/_api/headless_forms'))
            ->withMethod('POST')
            ->withHeader('Content-Type', 'multipart/form-data; boundary=probe')
            ->withParsedBody(['payload' => json_encode([
                'protocolVersion' => 1,
                'form' => $interaction['uid'],
                'state' => $interaction['state'],
                'expectedRevision' => $interaction['revision'],
                'action' => $action,
                'requestId' => $requestId ?? bin2hex(random_bytes(8)),
                'values' => (object)$values,
            ], JSON_THROW_ON_ERROR)])
            ->withUploadedFiles($uploaded);

        return $this->executeFrontendSubRequest($request);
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
     * Runs the clean-up command.
     *
     * @return int the number of ended runs and deleted interactions
     */
    protected function cleanUp(): int
    {
        $tester = new CommandTester($this->get(CleanUpFormInteractionsCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $pattern = '/^(\d+) abandoned submission\(s\) ended, (\d+) expired interaction\(s\) deleted, (\d+) orphaned upload folder\(s\) deleted\.$/';
        self::assertMatchesRegularExpression($pattern, trim($tester->getDisplay()));
        preg_match($pattern, trim($tester->getDisplay()), $matches);

        return (int)($matches[1] ?? 0) + (int)($matches[2] ?? 0);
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

    /**
     * @param list<string> $effects
     */
    protected function claimForeign(string $state, string $requestId, int $leaseUntil, int $deadline, array $effects): void
    {
        $this->connection(InteractionStore::INTERACTIONS)->update(InteractionStore::INTERACTIONS, [
            'status' => 'processing',
            'request_id' => $requestId,
            'fingerprint' => str_repeat('0', 64),
            'owner' => 'foreign-owner',
            'lease_until' => $leaseUntil,
            'deadline' => $deadline,
            'effects' => json_encode($effects, JSON_THROW_ON_ERROR),
        ], ['handle' => hash('sha256', $state)]);
    }

    protected function connection(string $table): Connection
    {
        return $this->get(ConnectionPool::class)->getConnectionForTable($table);
    }

    /**
     * A probe form rendered in the frontend, with the cookies of the response.
     *
     * @return array{\DOMXPath, \DOMElement, list<string>}
     */
    protected function nativePage(string $formId, string $url = 'http://localhost/form-probes'): array
    {
        $this->setUpFrontendRootPage(1, ['EXT:form/Configuration/Sets/Form/setup.typoscript', static::NATIVE_TYPOSCRIPT]);
        $response = $this->executeFrontendSubRequest(new InternalRequest($url));
        $xpath = $this->html($response);
        $form = self::element($xpath, sprintf('//form[@id="%s"]', $formId));
        $cookies = array_map(static fn (string $cookie): string => explode(';', $cookie)[0], $response->getHeader('Set-Cookie'));

        return [$xpath, $form, array_values($cookies)];
    }

    /**
     * Submits a native probe form like a browser: with its hidden inputs, an
     * empty honeypot and the values by identifier, a list for several
     * choices and null for a field that sends nothing (a radio group
     * without choice). The values of later pages continue on the page each
     * submission leads to, with its next button.
     *
     * @param array<string, string|list<string>|null> $values
     * @param list<array<string, string|list<string>|null>> $nextPages
     */
    protected function nativeSubmit(string $formId, array $values, string $url = 'http://localhost/form-probes', array $nextPages = []): \DOMXPath
    {
        [$xpath, $form, $cookies] = $this->nativePage($formId, $url);
        foreach ([$values, ...$nextPages] as $index => $pageValues) {
            if ($index > 0) {
                $form = self::element($xpath, sprintf('//form[@id="%s"]', $formId));
            }
            $fields = [];
            // The next button comes after the previous one and wins.
            foreach (self::nodes($xpath, './/input[not(@type="checkbox" or @type="radio")]|.//button', $form) as $input) {
                \assert($input instanceof \DOMElement);
                $fields[$input->getAttribute('name')] = $input->getAttribute('value');
            }
            foreach ($pageValues as $identifier => $value) {
                $name = sprintf('tx_form_formframework[%s][%s]', $formId, $identifier);
                if ($value === null) {
                    unset($fields[$name]);
                } else {
                    $fields[$name] = $value;
                }
            }
            $body = new Stream('php://temp', 'rw');
            $body->write(http_build_query($fields));
            $body->rewind();
            $request = (new InternalRequest('http://localhost' . $form->getAttribute('action')))
                ->withMethod('POST')
                ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
                ->withBody($body);
            if ($cookies !== []) {
                $request = $request->withHeader('Cookie', implode('; ', $cookies));
            }
            $response = $this->executeFrontendSubRequest($request);
            foreach ($response->getHeader('Set-Cookie') as $cookie) {
                $cookie = explode(';', $cookie)[0];
                $cookies = [...array_filter($cookies, static fn (string $kept): bool => explode('=', $kept)[0] !== explode('=', $cookie)[0]), $cookie];
            }
            $xpath = $this->html($response);
        }

        return $xpath;
    }

    protected function html(ResponseInterface $response): \DOMXPath
    {
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $document = new \DOMDocument();
        $document->loadHTML((string)$response->getBody(), LIBXML_NOERROR);

        return new \DOMXPath($document);
    }

    /**
     * @return list<\DOMNode|\DOMNameSpaceNode>
     */
    protected static function nodes(\DOMXPath $xpath, string $expression, ?\DOMNode $context = null): array
    {
        $nodes = $xpath->query($expression, $context);
        self::assertInstanceOf(\DOMNodeList::class, $nodes, $expression);

        return iterator_to_array($nodes, false);
    }

    protected static function element(\DOMXPath $xpath, string $expression): \DOMElement
    {
        $element = self::nodes($xpath, $expression)[0] ?? null;
        self::assertInstanceOf(\DOMElement::class, $element, $expression);

        return $element;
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

    /**
     * Each block as a line: list items indented by level with "-" or "1.",
     * strong as **text**, em as _text_, a link as [text](href target title).
     *
     * @param list<array<string, mixed>> $blocks
     * @return list<string>
     */
    protected static function outline(array $blocks, bool $marks = true): array
    {
        return array_map(static function (array $block) use ($marks): string {
            $links = array_column($block['markDefs'], null, '_key');
            $line = '';
            foreach ($block['children'] as $span) {
                $text = $span['text'];
                foreach ($marks ? $span['marks'] : [] as $mark) {
                    $text = match ($mark) {
                        'strong' => '**' . $text . '**',
                        'em' => '_' . $text . '_',
                        default => sprintf('[%s](%s)', $text, implode(' ', array_filter([$links[$mark]['href'], $links[$mark]['target'], $links[$mark]['title']]))),
                    };
                }
                $line .= $text;
            }
            if (!$marks || !isset($block['listItem'])) {
                return $line;
            }

            return str_repeat('  ', $block['level'] - 1) . ($block['listItem'] === 'bullet' ? '- ' : '1. ') . $line;
        }, $blocks);
    }

    /**
     * @template T
     * @param T $typo3v13
     * @param T $typo3v14
     * @return T
     */
    protected static function byVersion(mixed $typo3v13, mixed $typo3v14): mixed
    {
        return (new Typo3Version())->getMajorVersion() >= 14 ? $typo3v14 : $typo3v13;
    }

    /**
     * The text of Portable Text, a line per block.
     *
     * @param list<array<string, mixed>> $blocks
     */
    protected static function plain(array $blocks): string
    {
        return implode("\n", self::outline($blocks, false));
    }
}
