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
        $observation->returned($observation->started('SaveToDatabase'), true, false, false, '');

        $result = $observation->result(new \RuntimeException('A variant condition failed.', 1796050501), static fn (): ?string => null, static fn (): array => []);

        self::assertSame(['status' => 'failed', 'http' => 500, 'body' => ['code' => 'internal_error', 'outcome' => 'partial', 'retryAllowed' => false]], $result);
    }

    #[Test]
    public function anExceptionBetweenFinishersWithoutEffectsIsUnknownAfterProgressAndNoneBefore(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        self::assertSame('none', $observation->result(new \RuntimeException('', 1796050502), static fn (): ?string => null, static fn (): array => [])['body']['outcome']);

        $observation->returned($observation->started('Confirmation'), true, false, false, 'Thanks');
        self::assertSame('unknown', $observation->result(new \RuntimeException('', 1796050503), static fn (): ?string => null, static fn (): array => [])['body']['outcome']);
    }

    #[Test]
    public function aConfirmationWithAContentElementAnswersItInsteadOfItsMessage(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        $observation->returned($observation->started('Confirmation'), true, false, false, '', '12');
        $observation->returned($observation->started('Confirmation'), true, false, false, '<p>Thanks</p>');
        $observation->returned($observation->started('Confirmation'), false, false, false, '', 13);
        $observation->returned($observation->started('Confirmation'), true, false, false, '', 14);
        $configured = null;

        $result = $observation->result(null, static fn (): ?string => null, static function (array $uids) use (&$configured): array {
            $configured = $uids;

            return [['uid' => 12]];
        });

        self::assertSame(['12', 14], $configured);
        self::assertSame(['message' => ['format' => 'plain', 'text' => 'Thanks'], 'content' => [['uid' => 12]], 'navigation' => null, 'results' => []], $result['body']['completion']);
    }
}
