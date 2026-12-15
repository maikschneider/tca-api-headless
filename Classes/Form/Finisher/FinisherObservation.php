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
 * A cancellation of the chain completes the run like in EXT:form: the
 * finishers after it don't run. On TYPO3 14 a finisher's FinisherException
 * is caught and turned into a cancellation; the exception it logs tells the
 * two apart.
 *
 * @internal
 */
final class FinisherObservation
{
    /** @var list<array{identifier: string, state: 'started'|'returned'|'threw', enabled?: bool, cancelled?: bool, finisherException?: bool, message?: string|null, contentElement?: mixed, result?: array<string, mixed>|null, resultException?: \Throwable, exception?: \Throwable}> */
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
     * @param \Throwable|null $finisherException the FinisherException a TYPO3 14 finisher caught and logged
     * @param string|null $message the message of a confirmation, as its template gets it
     * @param mixed $contentElement the content element a confirmation shows instead of its message, as configured
     */
    public function returned(int $record, bool $enabled, bool $cancelled, ?\Throwable $finisherException, ?string $message = null, mixed $contentElement = null): void
    {
        $this->records[$record] = [
            'state' => 'returned',
            'enabled' => $enabled,
            'cancelled' => $cancelled,
            'finisherException' => $finisherException !== null,
            'message' => $message,
            'contentElement' => $contentElement,
        ] + ($finisherException !== null ? ['exception' => $finisherException] : []) + $this->records[$record];
        if ($this->isEffect($this->records[$record])) {
            ($this->guard)?->__invoke($this->effects());
        }
    }

    /**
     * Records the result of a finisher that returned: what its adapter
     * answers of its run, else what the API reads of a finisher of EXT:form.
     * What the adapter throws fails the run after that finisher: the run of
     * the finisher still counts.
     *
     * @param array<string, mixed>|null $result the result of a finisher of EXT:form
     * @throws \JsonException if the result is no JSON
     */
    public function answer(int $record, FinisherContext $finisherContext, ?array $result = null): void
    {
        try {
            $adapter = $this->formSupport->finisher($this->records[$record]['identifier'])['adapter'] ?? null;
            if ($adapter !== null) {
                $result = $adapter->result($finisherContext);
            }
            if ($result !== null) {
                json_encode($result, JSON_THROW_ON_ERROR);
            }
        } catch (\Throwable $exception) {
            $this->records[$record]['resultException'] = $exception;
            throw $exception;
        }
        $this->records[$record]['result'] = $result;
    }

    public function threw(int $record, \Throwable $exception, bool $cancelled): void
    {
        $this->records[$record] = ['state' => 'threw', 'exception' => $exception, 'cancelled' => $cancelled] + $this->records[$record];
    }

    /**
     * Whether the API answers what the finisher produces: a message, a
     * navigation target or the result of a finisher of EXT:form.
     */
    public function isAnswered(string $identifier): bool
    {
        $finisher = $this->formSupport->finisher($identifier);

        return isset($finisher['message']) || isset($finisher['navigation']) || isset($finisher['result']);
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
     * @param \Closure(list<string>): list<array<string, mixed>> $message the confirmation messages, as their templates get them, as Portable Text
     * @return array{status: 'completed'|'failed', http: int, body: array<string, mixed>, exception?: \Throwable|null}
     */
    public function result(?\Throwable $thrown, \Closure $navigation, \Closure $content, \Closure $message): array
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
                        return $this->failed('internal_error', $this->effects() !== [] ? 'partial' : 'none', $thrown);
                    }
                }
                // Thrown between finishers (e.g. by a variant condition): what ran before is all that is known.
                return $this->failed('internal_error', $this->effects() !== [] ? 'partial' : ($this->records === [] ? 'none' : 'unknown'), $thrown);
            }
            if ($thrown instanceof PropagateResponseException && ($this->formSupport->finisher($failing['identifier'])['navigation'] ?? false)) {
                $url = $navigation($thrown->getResponse()->getHeaderLine('Location'));

                return $url !== null
                    ? $this->completed([], [], ['url' => $url, 'mode' => 'replace'], [...$this->results(), ['finisher' => $failing['identifier']]], $failing['cancelled'] ?? false)
                    : $this->failed('navigation_rejected', $this->outcome($failing), $thrown);
            }

            return $this->failed($thrown instanceof FinisherException ? 'finisher_exception' : 'finisher_error', $this->outcome($failing), $thrown);
        }

        $messages = [];
        $contentElements = [];
        $cancelled = false;
        foreach ($this->records as $record) {
            if ($record['finisherException'] ?? false) {
                return $this->failed('finisher_exception', $this->outcome($record), $record['exception'] ?? null);
            }
            $cancelled = $cancelled || ($record['cancelled'] ?? false);
            if (!($record['enabled'] ?? false) || !($this->formSupport->finisher($record['identifier'])['message'] ?? false)) {
                continue;
            }
            if (($record['contentElement'] ?? null) !== null) {
                $contentElements[] = $record['contentElement'];
            } else {
                $messages[] = $record['message'] ?? '';
            }
        }

        return $this->completed($messages === [] ? [] : $message($messages), $contentElements === [] ? [] : $content($contentElements), null, $this->results(), $cancelled);
    }

    /**
     * The finishers that ran, in their order, each with what the API answers
     * of its run if anything.
     *
     * @return list<array{finisher: string, result?: object}>
     */
    private function results(): array
    {
        $results = [];
        foreach ($this->records as $record) {
            if ($record['state'] !== 'returned' || !($record['enabled'] ?? false)) {
                continue;
            }
            $results[] = ['finisher' => $record['identifier']] + (($record['result'] ?? null) !== null ? ['result' => (object)$record['result']] : []);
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

    /**
     * @param list<array<string, mixed>> $message
     * @param list<array<string, mixed>> $content
     * @param array{url: string, mode: 'replace'}|null $navigation
     * @param list<array{finisher: string, result?: object}> $results
     * @param bool $cancelled whether a finisher cancelled the ones after it
     * @return array{status: 'completed', http: int, body: array<string, mixed>}
     */
    private function completed(array $message, array $content, ?array $navigation, array $results, bool $cancelled): array
    {
        return ['status' => 'completed', 'http' => 200, 'body' => ['completion' => ['message' => $message, 'content' => $content, 'navigation' => $navigation, 'results' => $results, 'cancelled' => $cancelled]]];
    }

    /**
     * @param \Throwable|null $exception what failed the run, for the log only
     * @return array{status: 'failed', http: int, body: array<string, mixed>, exception: \Throwable|null}
     */
    private function failed(string $code, string $outcome, ?\Throwable $exception): array
    {
        return ['status' => 'failed', 'http' => 500, 'body' => ['code' => $code, 'outcome' => $outcome, 'retryAllowed' => false], 'exception' => $exception];
    }
}
