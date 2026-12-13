<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\Test;

/**
 * A finisher that cancels the chain (FinisherContext::cancel()) completes the
 * form like in the frontend: the finishers after it don't run. 1610 saves,
 * confirms, cancels and would then mail and confirm again; 1664 cancels in a
 * replacing variant. A FinisherException, which TYPO3 14 turns into a
 * cancellation, still fails (FormLifecycleTest).
 */
final class FormCancellationTest extends AbstractFormTestCase
{
    protected const NATIVE_TYPOSCRIPT = 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form-cancellation.typoscript';

    #[Test]
    public function aCancellationCompletesWithTheFinishersThatRan(): void
    {
        $begin = $this->begin(1610);
        $response = $this->submit($begin, ['name' => 'Jane']);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsCompleted', $response);
        $completion = $this->uncached($response, 200)['completion'];

        self::assertSame('Saved Jane', self::plain($completion['message']));
        self::assertSame(
            ['content' => [], 'navigation' => null, 'results' => [['finisher' => 'SaveToDatabase'], ['finisher' => 'Confirmation'], ['finisher' => 'Probe']], 'cancelled' => true],
            array_diff_key($completion, ['message' => true]),
        );
        self::assertSame('completed', $this->interactionRow($begin['state'])['status']);
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails(), 'no finisher runs after the cancelling one');
    }

    #[Test]
    public function theFrontendCompletesTheSameWay(): void
    {
        $native = $this->nativeSubmit('probe-cancel-1610', ['name' => 'Jane']);
        $text = (string)preg_replace('/\s+/', ' ', (string)self::element($native, '//body')->textContent);

        self::assertStringContainsString('Saved Jane', $text);
        self::assertStringNotContainsString('Never shown', $text);
        self::assertSame([], self::nodes($native, '//form[@id="probe-cancel-1610"]'), 'the form is finished');
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aCancelledRunIsStoredAndNeverRunsAgain(): void
    {
        $begin = $this->begin(1610);
        $completed = $this->uncached($this->submit($begin, ['name' => 'Jane'], 'attempt-0001'), 200);

        self::assertSame($completed, $this->uncached($this->submit($begin, ['name' => 'Jane'], 'attempt-0001'), 200));
        self::assertSame($completed, $this->uncached($this->resume(1610, $begin['state']), 200));
        self::assertSame('interaction_terminal', $this->uncached($this->submit($begin, ['name' => 'Jane'], 'attempt-0002'), 409)['code']);
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aCancellationInAReplacingVariantCompletes(): void
    {
        $completion = $this->uncached($this->submit($this->begin(1664), ['name' => 'Jane', 'mode' => 'cancel']), 200)['completion'];

        self::assertSame([[], [['finisher' => 'SaveToDatabase'], ['finisher' => 'Probe']], true], [$completion['message'], $completion['results'], $completion['cancelled']]);
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function theResultOfTheCancellingFinisherIsAnswered(): void
    {
        // Its adapter fails to read it: the run fails after the effect.
        $failed = $this->uncached($this->submit($this->begin(1664), ['name' => 'Jane', 'mode' => 'cancelResultException']), 500);

        self::assertSame(['failed', 'internal_error', 'partial'], [$failed['status'], $failed['code'], $failed['outcome']]);
        self::assertSame([], $this->mails());
    }
}
