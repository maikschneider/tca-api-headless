<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\CountingDriverMiddleware;
use MaikSchneider\TcaApiHeadless\Tests\Functional\QueryCounting\QueryCounter;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * Budgets of whole form requests: the queries of the budget forms of the
 * site "performance" (page 9006), with 1, 10 and 50 ContentElement
 * elements, each showing a content element of its own and followed by a
 * required text field, and a Confirmation finisher that shows a content
 * element.
 */
final class FormQueryCountTest extends AbstractFormTestCase
{
    private const BASE = 'http://performance.localhost';

    /** The content element uid of each budget form by its number of elements. */
    private const FORMS = [1 => 92001, 10 => 92010, 50 => 92050];

    /** The queries of a new interaction. */
    private const BEGIN_QUERIES = 15;

    /** The queries of a submission that answers with the page and its errors. */
    private const INVALID_QUERIES = 18;

    /** The queries of a submission that runs the finishers. */
    private const FINISHED_QUERIES = 21;

    protected array $configurationToUseInTestInstance = [
        'MAIL' => [
            'transport' => 'mbox',
            'transport_mbox_file' => self::MAILBOX,
            'defaultMailFromAddress' => 'noreply@example.com',
        ],
        'DB' => [
            'Connections' => [
                'Default' => [
                    'driverMiddlewares' => [
                        'tca-api-headless/query-counter' => ['target' => CountingDriverMiddleware::class],
                    ],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Performance/pages.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Performance/tt_content.csv');
        // The first request of the process fills caches the others share.
        $this->begin(self::FORMS[1], self::BASE);
    }

    #[Test]
    public function contentElementsCostNoQueryOfTheirOwn(): void
    {
        $counts = [];
        foreach (self::FORMS as $size => $uid) {
            [$counts[$size], $interaction] = $this->counted(fn (): ResponseInterface => $this->request(self::BASE . '/_api/headless_forms/' . $uid), 200);
            self::assertCount(2 * $size, $interaction['definition']['elements']);
            self::assertSame(self::notes($size), self::contentHeaders($interaction));
        }

        self::assertCount(1, array_unique($counts), json_encode($counts, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(self::BEGIN_QUERIES, max($counts), json_encode($counts, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function submissionsCostAConstantNumberOfQueries(): void
    {
        $invalid = [];
        $finished = [];
        // The first submission of the process fills caches the others share.
        $this->submit($this->begin(self::FORMS[1], self::BASE), [], base: self::BASE);
        foreach (self::FORMS as $size => $uid) {
            $interaction = $this->begin($uid, self::BASE);
            $values = [];
            for ($i = 1; $i <= $size; $i++) {
                $values['field-' . $i] = 'Value ' . $i;
            }

            // An empty last field: the page again, with its content.
            [$invalid[$size], $response] = $this->counted(fn (): ResponseInterface => $this->submit($interaction, ['field-' . $size => ''] + $values, base: self::BASE), 422);
            self::assertSame(self::notes($size), self::contentHeaders($response));
            [$finished[$size], $response] = $this->counted(fn (): ResponseInterface => $this->submit($response + ['uid' => $uid], $values, base: self::BASE), 200);
            self::assertSame('Privacy', $response['completion']['content'][0]['header'] ?? null);
        }

        self::assertCount(1, array_unique($invalid), json_encode($invalid, JSON_THROW_ON_ERROR));
        self::assertCount(1, array_unique($finished), json_encode($finished, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(self::INVALID_QUERIES, max($invalid), json_encode($invalid, JSON_THROW_ON_ERROR));
        self::assertLessThanOrEqual(self::FINISHED_QUERIES, max($finished), json_encode($finished, JSON_THROW_ON_ERROR));
    }

    /**
     * @param \Closure(): ResponseInterface $request
     * @return array{int, array<string, mixed>} the queries and the response body
     */
    private function counted(\Closure $request, int $status): array
    {
        QueryCounter::start();
        $response = $request();
        $count = QueryCounter::stop();

        return [$count, $this->uncached($response, $status)];
    }

    /**
     * @return list<string> the headers of the content elements the budget form with $size elements shows
     */
    private static function notes(int $size): array
    {
        return array_map(static fn (int $i): string => 'Note ' . $i, range(1, $size));
    }

    /**
     * @param array<string, mixed> $interaction
     * @return list<string|null> the headers of the content of its ContentElement elements
     */
    private static function contentHeaders(array $interaction): array
    {
        $headers = [];
        foreach ($interaction['definition']['elements'] as $element) {
            if ($element['type'] === 'ContentElement') {
                $headers[] = $element['content']['header'] ?? null;
            }
        }

        return $headers;
    }
}
