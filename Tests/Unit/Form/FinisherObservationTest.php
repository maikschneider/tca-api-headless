<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Form;

use MaikSchneider\TcaApiHeadless\Form\Finisher\FinisherObservation;
use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Form\Domain\Finishers\Exception\FinisherException;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FinisherObservationTest extends UnitTestCase
{
    #[Test]
    public function anExceptionBetweenFinishersKeepsTheEffectsBefore(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        $observation->returned($observation->started('SaveToDatabase'), true, false, null);

        $thrown = new \RuntimeException('A variant condition failed.', 1796050501);
        $result = $observation->result($thrown, static fn (): ?string => null, static fn (): array => [], static fn (): array => []);

        self::assertSame(['status' => 'failed', 'http' => 500, 'body' => ['code' => 'internal_error', 'outcome' => 'partial', 'retryAllowed' => false], 'exception' => $thrown], $result);
    }

    #[Test]
    public function anExceptionBetweenFinishersWithoutEffectsIsUnknownAfterProgressAndNoneBefore(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        self::assertSame('none', $observation->result(new \RuntimeException('', 1796050502), static fn (): ?string => null, static fn (): array => [], static fn (): array => [])['body']['outcome']);

        $observation->returned($observation->started('Confirmation'), true, false, null, 'Thanks');
        self::assertSame('unknown', $observation->result(new \RuntimeException('', 1796050503), static fn (): ?string => null, static fn (): array => [], static fn (): array => [])['body']['outcome']);
    }

    #[Test]
    public function aConfirmationWithAContentElementAnswersItInsteadOfItsMessage(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        $observation->returned($observation->started('Confirmation'), true, false, null, null, '12');
        $observation->returned($observation->started('Confirmation'), true, false, null, '<p>Thanks</p>');
        $observation->returned($observation->started('Confirmation'), false, false, null, null, 13);
        $observation->returned($observation->started('Confirmation'), true, false, null, null, 14);
        $configured = null;
        $messages = null;

        $result = $observation->result(null, static fn (): ?string => null, static function (array $uids) use (&$configured): array {
            $configured = $uids;

            return [['uid' => 12]];
        }, static function (array $html) use (&$messages): array {
            $messages = $html;

            return [['_type' => 'block']];
        });

        self::assertSame(['12', 14], $configured);
        self::assertSame(['<p>Thanks</p>'], $messages);
        self::assertSame([
            'message' => [['_type' => 'block']],
            'content' => [['uid' => 12]],
            'navigation' => null,
            'results' => [['finisher' => 'Confirmation'], ['finisher' => 'Confirmation'], ['finisher' => 'Confirmation']],
            'cancelled' => false,
        ], $result['body']['completion'], 'the disabled confirmation did not run');
    }

    #[Test]
    public function aCancellationCompletesAndAFinisherExceptionFails(): void
    {
        $cancelled = new FinisherObservation(new FormSupport());
        $cancelled->returned($cancelled->started('SaveToDatabase'), true, true, null);
        $result = $cancelled->result(null, static fn (): ?string => null, static fn (): array => [], static fn (): array => []);
        self::assertSame(['completed', [['finisher' => 'SaveToDatabase']], true], [$result['status'], $result['body']['completion']['results'], $result['body']['completion']['cancelled']]);

        // TYPO3 14 cancels the chain on a FinisherException.
        $failed = new FinisherObservation(new FormSupport());
        $exception = new FinisherException('The database refused the record.', 1797360201);
        $failed->returned($failed->started('SaveToDatabase'), true, true, $exception);
        $result = $failed->result(null, static fn (): ?string => null, static fn (): array => [], static fn (): array => []);
        self::assertSame(['code' => 'finisher_exception', 'outcome' => 'unknown', 'retryAllowed' => false], $result['body']);
        self::assertSame($exception, $result['exception'] ?? null, 'the caught exception is kept for the log');
    }
}
