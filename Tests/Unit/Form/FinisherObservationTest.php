<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Form;

use MaikSchneider\TcaApiHeadless\Form\Finisher\FinisherObservation;
use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FinisherObservationTest extends UnitTestCase
{
    #[Test]
    public function anExceptionBetweenFinishersKeepsTheEffectsBefore(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        $observation->returned($observation->started('SaveToDatabase'), true, false, false);

        $result = $observation->result(new \RuntimeException('A variant condition failed.', 1796050501), static fn (): ?string => null, static fn (): array => [], static fn (): array => []);

        self::assertSame(['status' => 'failed', 'http' => 500, 'body' => ['code' => 'internal_error', 'outcome' => 'partial', 'retryAllowed' => false]], $result);
    }

    #[Test]
    public function anExceptionBetweenFinishersWithoutEffectsIsUnknownAfterProgressAndNoneBefore(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        self::assertSame('none', $observation->result(new \RuntimeException('', 1796050502), static fn (): ?string => null, static fn (): array => [], static fn (): array => [])['body']['outcome']);

        $observation->returned($observation->started('Confirmation'), true, false, false, 'Thanks');
        self::assertSame('unknown', $observation->result(new \RuntimeException('', 1796050503), static fn (): ?string => null, static fn (): array => [], static fn (): array => [])['body']['outcome']);
    }

    #[Test]
    public function aConfirmationWithAContentElementAnswersItInsteadOfItsMessage(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        $observation->returned($observation->started('Confirmation'), true, false, false, null, '12');
        $observation->returned($observation->started('Confirmation'), true, false, false, '<p>Thanks</p>');
        $observation->returned($observation->started('Confirmation'), false, false, false, null, 13);
        $observation->returned($observation->started('Confirmation'), true, false, false, null, 14);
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
        $cancelled->returned($cancelled->started('SaveToDatabase'), true, true, false);
        $result = $cancelled->result(null, static fn (): ?string => null, static fn (): array => [], static fn (): array => []);
        self::assertSame(['completed', [['finisher' => 'SaveToDatabase']], true], [$result['status'], $result['body']['completion']['results'], $result['body']['completion']['cancelled']]);

        // TYPO3 14 cancels the chain on a FinisherException.
        $failed = new FinisherObservation(new FormSupport());
        $failed->returned($failed->started('SaveToDatabase'), true, true, true);
        self::assertSame(['code' => 'finisher_exception', 'outcome' => 'unknown', 'retryAllowed' => false], $failed->result(null, static fn (): ?string => null, static fn (): array => [], static fn (): array => [])['body']);
    }
}
