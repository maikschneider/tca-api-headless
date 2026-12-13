<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Variants that replace the finishers, of the form and of its prototype. The
 * finishers run are those the variants left when the form was bound, like in
 * the frontend; a variant whose condition matches only while a finisher runs
 * replaces nothing that runs.
 *
 * Form 1662 saves with topic "base" and confirms "Base {name}"; for the route
 * "variant" a variant replaces that by saving with topic "variant", a mail
 * and a confirmation, both with the uid the save inserted, and the route
 * field is disabled for the mail. Another variant matches only while
 * SaveToDatabase runs. A variant of the prototype replaces the finishers of
 * form 1663 by saving with topic "prototype" and a confirmation. Form 1664
 * runs SaveToDatabase, the Probe finisher in the mode sent and a mail
 * instead of its confirmation when a mode is sent.
 */
final class FormFinisherVariantsTest extends AbstractFormTestCase
{
    protected const NATIVE_TYPOSCRIPT = 'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/form-finishers.typoscript';

    /**
     * @return iterable<string, array{int, array<string, string>, string, list<array{name: string, topic: string}>, list<string>}>
     */
    public static function chains(): iterable
    {
        yield 'the finishers of the definition' => [1662, ['name' => 'Jane', 'route' => 'base'], 'Base Jane', [['name' => 'Jane', 'topic' => 'base']], []];
        yield 'the finishers of a variant of the form' => [1662, ['name' => 'Jane', 'route' => 'variant'], 'Variant Jane #1', [['name' => 'Jane', 'topic' => 'variant']], ['Variant Jane #1']];
        yield 'the finishers of a variant of the prototype' => [1663, ['name' => 'Jane'], 'Prototype Jane #1', [['name' => 'Jane', 'topic' => 'prototype']], []];
        // While binding, the form state has no value of the page submitted: the condition matches only later.
        yield 'the finishers of binding for a condition on the stored value' => [1662, ['name' => 'Jane', 'route' => 'stored'], 'Base Jane', [['name' => 'Jane', 'topic' => 'base']], []];
    }

    /**
     * @param array<string, string> $values
     * @param list<array{name: string, topic: string}> $rows
     * @param list<string> $mails
     */
    #[Test]
    #[DataProvider('chains')]
    public function theApiRunsTheFinishersTheNativeFormRuns(int $uid, array $values, string $message, array $rows, array $mails): void
    {
        $formId = ($uid === 1662 ? 'probe-replaced-finishers-' : 'probe-prototype-finishers-') . $uid;
        $native = $this->nativeSubmit($formId, $values);
        $nativeText = (string)self::element($native, '//body')->textContent;
        self::assertStringContainsString($message, $nativeText);
        self::assertStringNotContainsString('Replaced while running', $nativeText);
        $this->assertRan($rows, $mails);
        $this->forgetRuns();

        $completed = $this->uncached($this->submit($this->begin($uid), $values), 200);

        $finishers = $mails === [] ? ['SaveToDatabase', 'Confirmation'] : ['SaveToDatabase', 'EmailToReceiver', 'Confirmation'];
        self::assertSame($message, self::plain($completed['completion']['message']));
        self::assertSame(
            ['content' => [], 'navigation' => null, 'results' => array_map(static fn (string $finisher): array => ['finisher' => $finisher], $finishers)],
            array_diff_key($completed['completion'], ['message' => true]),
        );
        $this->assertRan($rows, $mails);
    }

    #[Test]
    public function aVariantReplacesTheFinishersOnlyForTheAnswersItsConditionReads(): void
    {
        $begin = $this->begin(1662);

        self::assertSame('Base Jane', self::plain($this->uncached($this->submit($begin, ['name' => 'Jane', 'route' => 'other']), 200)['completion']['message']));
        self::assertSame([['name' => 'Jane', 'topic' => 'base']], $this->submissions());
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aFieldDisabledForAFinisherOfTheReplacementStaysOutOfIt(): void
    {
        $this->uncached($this->submit($this->begin(1662), ['name' => 'Jane', 'route' => 'variant']), 200);

        $mail = (string)file_get_contents(self::MAILBOX);
        self::assertStringContainsString('Name', $mail);
        self::assertStringNotContainsString('Route', $mail, 'The replacing EmailToReceiver runs under its identifier.');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function failures(): iterable
    {
        yield 'a cancellation' => ['cancel', 'finisher_cancelled'];
        yield 'an unexpected exception' => ['runtimeException', 'finisher_error'];
        yield 'a lost claim' => ['reapSelf', 'processing_orphaned'];
    }

    #[Test]
    #[DataProvider('failures')]
    public function aFailureInTheReplacementIsClassifiedAndStopsTheRun(string $mode, string $code): void
    {
        $begin = $this->begin(1664);

        $failed = $this->uncached($this->submit($begin, ['name' => 'Jane', 'mode' => $mode]), 500);

        self::assertSame(['failed', $code, 'partial', false], [$failed['status'], $failed['code'], $failed['outcome'], $failed['retryAllowed']]);
        self::assertSame('failed', $this->interactionRow($begin['state'])['status']);
        self::assertSame(1, $this->rows(self::SUBMISSIONS), 'SaveToDatabase of the replacement ran');
        self::assertSame([], $this->mails(), 'no finisher runs after the failing one');
    }

    #[Test]
    public function withoutTheReplacementTheFinishersOfTheDefinitionRun(): void
    {
        $completed = $this->uncached($this->submit($this->begin(1664), ['name' => 'Jane', 'mode' => '']), 200);

        self::assertSame('Base Jane', self::plain($completed['completion']['message']));
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function aReplacementByAnUnsupportedFinisherFailsBeforeAnyEffect(): void
    {
        // A hook adds the variant when the form is built: only the bound form shows it.
        $begin = $this->begin(1665);

        self::assertSame('unsupported_form_configuration', $this->uncached($this->submit($begin, ['name' => 'unsupported']), 501)['code']);
        self::assertSame('active', $this->interactionRow($begin['state'])['status']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS) + $this->rows(InteractionStore::ATTEMPTS));

        self::assertSame('completed', $this->uncached($this->submit($begin, ['name' => 'Jane']), 200)['status']);
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
    }

    /**
     * @param list<array{name: string, topic: string}> $rows
     * @param list<string> $mails
     */
    private function assertRan(array $rows, array $mails): void
    {
        self::assertSame($rows, $this->submissions());
        self::assertSame($mails, $this->mails());
    }

    /**
     * Empties the submissions, their uids included, and the mailbox.
     */
    private function forgetRuns(): void
    {
        $this->connection(self::SUBMISSIONS)->truncate(self::SUBMISSIONS);
        if (is_file(self::MAILBOX)) {
            unlink(self::MAILBOX);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function submissions(): array
    {
        return $this->connection(self::SUBMISSIONS)->select(['name', 'topic'], self::SUBMISSIONS)->fetchAllAssociative();
    }
}
