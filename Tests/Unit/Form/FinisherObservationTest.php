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

        $result = $observation->result(new \RuntimeException('A variant condition failed.', 1796050501), [], static fn (): ?string => null);

        self::assertSame(['status' => 'failed', 'http' => 500, 'body' => ['code' => 'internal_error', 'outcome' => 'partial', 'retryAllowed' => false]], $result);
    }

    #[Test]
    public function anExceptionBetweenFinishersWithoutEffectsIsUnknownAfterProgressAndNoneBefore(): void
    {
        $observation = new FinisherObservation(new FormSupport());
        self::assertSame('none', $observation->result(new \RuntimeException('', 1796050502), [], static fn (): ?string => null)['body']['outcome']);

        $observation->returned($observation->started('Confirmation'), true, false, false, 'Thanks');
        self::assertSame('unknown', $observation->result(new \RuntimeException('', 1796050503), [], static fn (): ?string => null)['body']['outcome']);
    }
}
