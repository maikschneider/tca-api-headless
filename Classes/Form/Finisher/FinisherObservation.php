<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use TYPO3\CMS\Core\Http\PropagateResponseException;
use TYPO3\CMS\Form\Domain\Finishers\Exception\FinisherException;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;

/**
 * What happened to the finishers of one run, recorded by their
 * ObservedFinisher wrappers, and the typed result derived from it. A result is
 * never derived from the HTML a finisher renders.
 *
 * Every cancellation of the chain is a failure: no supported finisher cancels
 * on purpose. On TYPO3 14 a finisher's FinisherException is caught and turned
 * into a cancellation; the exception it logs tells the two apart.
 *
 * @internal
 */
final class FinisherObservation
{
    /** @var list<array{identifier: string, state: 'started'|'returned'|'threw', enabled?: bool, cancelled?: bool, finisherException?: bool, output?: string, contentElement?: mixed, result?: array<string, mixed>|null, resultException?: \Throwable, exception?: \Throwable}> */
    private array $records = [];

    /** @var (\Closure(list<string>): void)|null */
    private ?\Closure $guard = null;

    public function __construct(private readonly FormSupport $formSupport)
    {
    }

    /**
     * Called before every finisher and after every effect with the effects so
     * far; throws to stop the run.
     *
     * @param \Closure(list<string>): void $guard
     */
    public function guardWith(\Closure $guard): void
    {
        $this->guard = $guard;
    }

    public function started(string $identifier): int
    {
        ($this->guard)?->__invoke($this->effects());
        $this->records[] = ['identifier' => $identifier, 'state' => 'started'];

        return \count($this->records) - 1;
    }

    /**
     * @param mixed $contentElement the content element a confirmation shows instead of its output, as configured
     */
    public function returned(int $record, bool $enabled, bool $cancelled, bool $finisherException, string $output, mixed $contentElement = null): void
    {
        $this->records[$record] = [
            'state' => 'returned',
            'enabled' => $enabled,
            'cancelled' => $cancelled,
            'finisherException' => $finisherException,
            'output' => $output,
            'contentElement' => $contentElement,
        ] + $this->records[$record];
        if ($this->isEffect($this->records[$record])) {
            ($this->guard)?->__invoke($this->effects());
        }
    }

    /**
     * Records what the adapter of a finisher that returned answers of its
     * run. What the adapter throws fails the run after that finisher: the
     * run of the finisher still counts.
     *
     * @throws \JsonException if the result is no JSON
     */
    public function answer(int $record, FinisherContext $finisherContext): void
    {
        try {
            $result = ($this->formSupport->finisher($this->records[$record]['identifier'])['adapter'] ?? null)?->result($finisherContext);
            if ($result !== null) {
                json_encode($result, JSON_THROW_ON_ERROR);
            }
        } catch (\Throwable $exception) {
            $this->records[$record]['resultException'] = $exception;
            throw $exception;
        }
        $this->records[$record]['result'] = $result;
    }

    public function threw(int $record, \Throwable $exception): void
    {
        $this->records[$record] = ['state' => 'threw', 'exception' => $exception] + $this->records[$record];
    }

    /**
     * Whether the API answers what the finisher produces: a message or a
     * navigation target.
     */
    public function isAnswered(string $identifier): bool
    {
        $finisher = $this->formSupport->finisher($identifier);

        return isset($finisher['message']) || isset($finisher['navigation']);
    }

    /**
     * @return list<string> identifiers of the finishers that took effect
     */
    public function effects(): array
    {
        return array_values(array_map(
            static fn (array $record): string => $record['identifier'],
            array_filter($this->records, $this->isEffect(...)),
        ));
    }

    /**
     * @param \Throwable|null $thrown what the run threw
     * @param \Closure(string): ?string $navigation the frontend URL of a redirect target, null if not on the site
     * @param \Closure(list<mixed>): list<array<string, mixed>> $content the content elements of their configured uids a visitor may see
     * @return array{status: 'completed'|'failed', http: int, body: array<string, mixed>}
     */
    public function result(?\Throwable $thrown, \Closure $navigation, \Closure $content): array
    {
        if ($thrown !== null) {
            $failing = null;
            foreach ($this->records as $record) {
                if ($record['state'] === 'threw' && ($record['exception'] ?? null) === $thrown) {
                    $failing = $record;
                }
            }
            if ($failing === null) {
                // Thrown by an adapter after its finisher ran: nothing ran since.
                foreach ($this->records as $record) {
                    if (($record['resultException'] ?? null) === $thrown) {
                        return $this->failed('internal_error', $this->effects() !== [] ? 'partial' : 'none');
                    }
                }
                // Thrown between finishers (e.g. by a variant condition): what ran before is all that is known.
                return $this->failed('internal_error', $this->effects() !== [] ? 'partial' : ($this->records === [] ? 'none' : 'unknown'));
            }
            if ($thrown instanceof PropagateResponseException && ($this->formSupport->finisher($failing['identifier'])['navigation'] ?? false)) {
                $url = $navigation($thrown->getResponse()->getHeaderLine('Location'));

                return $url !== null
                    ? $this->completed(null, [], ['url' => $url, 'mode' => 'replace'], $this->results())
                    : $this->failed('navigation_rejected', $this->outcome($failing));
            }

            return $this->failed($thrown instanceof FinisherException ? 'finisher_exception' : 'finisher_error', $this->outcome($failing));
        }

        $message = '';
        $contentElements = [];
        foreach ($this->records as $record) {
            if ($record['finisherException'] ?? false) {
                return $this->failed('finisher_exception', $this->outcome($record));
            }
            if ($record['cancelled'] ?? false) {
                return $this->failed('finisher_cancelled', $this->outcome($record));
            }
            if (!($record['enabled'] ?? false) || !($this->formSupport->finisher($record['identifier'])['message'] ?? false)) {
                continue;
            }
            if (($record['contentElement'] ?? null) !== null) {
                $contentElements[] = $record['contentElement'];
            } else {
                $message = trim($message . "\n" . self::plainText($record['output'] ?? ''));
            }
        }

        return $this->completed($message === '' ? null : ['format' => 'plain', 'text' => $message], $contentElements === [] ? [] : $content($contentElements), null, $this->results());
    }

    /**
     * What the adapters answered of the finishers that ran, in their order.
     *
     * @return list<array{finisher: string, result: object}>
     */
    private function results(): array
    {
        $results = [];
        foreach ($this->records as $record) {
            if (($record['result'] ?? null) !== null) {
                $results[] = ['finisher' => $record['identifier'], 'result' => (object)$record['result']];
            }
        }

        return $results;
    }

    /**
     * partial: a finisher took effect before; unknown: the failing one may
     * have taken effect itself; none otherwise. Unknown finishers count as
     * taking effect.
     *
     * @param array{identifier: string} $failing
     */
    private function outcome(array $failing): string
    {
        if ($this->effects() !== []) {
            return 'partial';
        }

        return ($this->formSupport->finisher($failing['identifier'])['effect'] ?? true) ? 'unknown' : 'none';
    }

    /**
     * @param array{identifier: string, state: string, enabled?: bool, finisherException?: bool} $record
     */
    private function isEffect(array $record): bool
    {
        return $record['state'] === 'returned'
            && ($record['enabled'] ?? false)
            && !($record['finisherException'] ?? false)
            && ($this->formSupport->finisher($record['identifier'])['effect'] ?? true);
    }

    private static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string)preg_replace(['/[ \t]+/', '/\s*\n\s*/'], [' ', "\n"], $text));
    }

    /**
     * @param array{format: 'plain', text: string}|null $message
     * @param list<array<string, mixed>> $content
     * @param array{url: string, mode: 'replace'}|null $navigation
     * @param list<array{finisher: string, result: object}> $results
     * @return array{status: 'completed', http: int, body: array<string, mixed>}
     */
    private function completed(?array $message, array $content, ?array $navigation, array $results): array
    {
        return ['status' => 'completed', 'http' => 200, 'body' => ['completion' => ['message' => $message, 'content' => $content, 'navigation' => $navigation, 'results' => $results]]];
    }

    /**
     * @return array{status: 'failed', http: int, body: array<string, mixed>}
     */
    private function failed(string $code, string $outcome): array
    {
        return ['status' => 'failed', 'http' => 500, 'body' => ['code' => $code, 'outcome' => $outcome, 'retryAllowed' => false]];
    }
}
