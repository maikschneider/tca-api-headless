<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Command\CleanUpFormInteractionsCommand;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The result of a submission is derived from what happened to the native
 * finishers, never from their output; a run is owned by one request, and an
 * abandoned run ends through the reaper without running again.
 */
final class FormLifecycleTest extends AbstractFormTestCase
{
    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function failingFinishers(): iterable
    {
        yield 'a cancellation' => [1610, 'finisher_cancelled', 'none'];
        // TYPO3 14 catches the exception in the finisher and cancels the chain; it must never pass as completed.
        yield 'a finisher exception' => [1611, 'finisher_exception', 'unknown'];
        yield 'an unexpected exception' => [1612, 'finisher_error', 'none'];
        yield 'a finisher exception after an effect' => [1614, 'finisher_exception', 'partial'];
        yield 'an unexpected exception after an effect' => [1615, 'finisher_error', 'partial'];
        yield 'a redirect to another site' => [1624, 'navigation_rejected', 'none'];
    }

    #[Test]
    #[DataProvider('failingFinishers')]
    public function aFailedRunIsClassifiedFromWhatHappenedToTheFinishers(int $uid, string $code, string $outcome): void
    {
        $data = $this->uncached($this->submit($this->begin($uid), ['name' => 'Jane'], 'attempt-0001'), 500);

        self::assertSame(['protocolVersion', 'status', 'state', 'requestId', 'code', 'outcome', 'retryAllowed'], array_keys($data));
        self::assertSame(['failed', 'attempt-0001', $code, $outcome, false], [$data['status'], $data['requestId'], $data['code'], $data['outcome'], $data['retryAllowed']]);
        self::assertSame($outcome === 'partial' ? 1 : 0, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails(), 'no finisher runs after the failing one');
    }

    #[Test]
    public function aRedirectIsANavigationResult(): void
    {
        $data = $this->uncached($this->submit($this->begin(1613), ['name' => 'Jane']), 200);

        self::assertSame(['message' => null, 'navigation' => ['url' => 'http://localhost/contact/thanks', 'mode' => 'replace']], $data['completion']);
        self::assertSame([], $this->mails(), 'nothing runs after the redirect');
    }

    #[Test]
    public function aRedirectToALanguageBaseOnAnotherHostIsANavigationResult(): void
    {
        $base = 'http://hosts.example.de';
        $data = $this->uncached($this->submit($this->begin(1630, $base), ['name' => 'Jane'], null, [], $base), 200);

        self::assertSame(['message' => null, 'navigation' => ['url' => 'http://hosts.example.de/danke', 'mode' => 'replace']], $data['completion']);
    }

    #[Test]
    public function aFailureAfterAnEffectIsStoredAndNeverRunsAgain(): void
    {
        $begin = $this->begin(1615);
        $failed = $this->uncached($this->submit($begin, ['name' => 'Jane'], 'attempt-0001'), 500);

        self::assertSame($failed, $this->uncached($this->submit($begin, ['name' => 'Jane'], 'attempt-0001'), 500));
        self::assertSame($failed, $this->uncached($this->resume(1615, $begin['state']), 500));
        self::assertSame('interaction_terminal', $this->uncached($this->submit($begin, ['name' => 'Jane'], 'attempt-0002'), 409)['code']);
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function aRunOfAnotherRequestIsReportedAsProcessingAndLeftAlone(): void
    {
        // Simulated parallelism: another request owns the run and is still at it.
        $begin = $this->begin(1600);
        $values = self::CONTACT_VALUES + [$begin['definition']['honeypot'] => ''];
        $deadline = time() + InteractionStore::DEADLINE;
        $this->claimForeign($begin['state'], 'foreign-attempt', time() + InteractionStore::LEASE, $deadline, []);
        $before = $this->interactionRow($begin['state']);

        foreach ([$this->submit($begin, $values, 'another-attempt'), $this->resume(1600, $begin['state'])] as $response) {
            self::assertSame('2', $response->getHeaderLine('Retry-After'));
            self::assertSame([
                'protocolVersion' => 1,
                'status' => 'processing',
                'state' => $begin['state'],
                'revision' => 1,
                'requestId' => 'foreign-attempt',
                'pollAfterSeconds' => 2,
                'processingDeadline' => gmdate('Y-m-d\TH:i:s\Z', $deadline),
            ], $this->uncached($response, 202));
        }
        self::assertSame($before, $this->interactionRow($begin['state']), 'owner, lease, deadline and revision unchanged');
        self::assertSame(0, $this->rows(InteractionStore::ATTEMPTS) + $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function anAbandonedRunEndsThroughTheReaperOnly(): void
    {
        $withEffect = $this->begin(1600);
        $withoutEffect = $this->begin(1600);
        $this->claimForeign($withEffect['state'], 'lost-attempt-1', time() - 1, time() + 60, ['SaveToDatabase']);
        $this->claimForeign($withoutEffect['state'], 'lost-attempt-2', time() + 30, time() - 1, []);

        self::assertSame(202, $this->resume(1600, $withEffect['state'])->getStatusCode(), 'resume does not reap');
        self::assertSame(2, $this->cleanUp());

        $resumed = $this->uncached($this->resume(1600, $withEffect['state']), 500);
        self::assertSame(['failed', 'lost-attempt-1', 'processing_orphaned', 'partial', false], [$resumed['status'], $resumed['requestId'], $resumed['code'], $resumed['outcome'], $resumed['retryAllowed']]);
        self::assertSame('unknown', $this->uncached($this->resume(1600, $withoutEffect['state']), 500)['outcome']);
        self::assertSame('interaction_terminal', $this->uncached($this->submit($withEffect, self::CONTACT_VALUES, 'fresh-attempt'), 409)['code']);
        self::assertSame(0, $this->cleanUp(), 'a terminal run is never reaped again');
        self::assertSame(0, $this->rows(self::SUBMISSIONS), 'nothing ran again');
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aRunThatLostItsClaimStopsBeforeTheNextFinisher(): void
    {
        $begin = $this->begin(1616);

        $data = $this->uncached($this->submit($begin, ['name' => 'Jane'], 'late-attempt'), 500);

        self::assertSame(['processing_orphaned', 'partial'], [$data['code'], $data['outcome']], 'the reaper\'s result is kept');
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails(), 'the finisher after the lost claim never ran');
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function unsupportedForms(): iterable
    {
        yield 'an unsupported finisher' => [1617];
        yield 'a variant that replaces the finishers' => [1618];
        yield 'an unsupported element' => [1619];
        yield 'more than one page' => [1620];
        yield 'no form selected' => [1622];
    }

    #[Test]
    #[DataProvider('unsupportedForms')]
    public function anUnsupportedFormIsRejectedBeforeAnInteractionBegins(int $uid): void
    {
        self::assertSame(['protocolVersion' => 1, 'status' => 'error', 'code' => 'unsupported_form_configuration'], $this->uncached($this->request('http://localhost/_api/headless_forms/' . $uid), 501));
        self::assertSame(0, $this->rows(InteractionStore::INTERACTIONS));
    }

    #[Test]
    public function aFormThatBecameUnsupportedIsRejectedBeforeAnyEffect(): void
    {
        $begin = $this->begin(1600);
        $this->selectForm(1600, 'probe-variant-finishers');

        $data = $this->uncached($this->submit($begin, ['name' => 'Jane']), 501);

        self::assertSame('unsupported_form_configuration', $data['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS) + $this->rows(InteractionStore::ATTEMPTS));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aFormThatChangedConflicts(): void
    {
        $begin = $this->begin(1600);
        $this->selectForm(1600, 'probe-partial');

        self::assertSame('definition_changed', $this->uncached($this->submit($begin, ['name' => 'Jane']), 409)['code']);
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
    }

    #[Test]
    public function theCleanUpDeletesExpiredInteractionsOnly(): void
    {
        $expired = $this->begin(1600);
        $current = $this->begin(1600);
        $running = $this->begin(1600);
        $this->connection(InteractionStore::INTERACTIONS)->update(InteractionStore::INTERACTIONS, ['expires' => time() - 1], ['handle' => hash('sha256', $expired['state'])]);
        $this->claimForeign($running['state'], 'running-attempt', time() + 30, time() + 60, []);
        $this->connection(InteractionStore::INTERACTIONS)->update(InteractionStore::INTERACTIONS, ['expires' => time() - 1], ['handle' => hash('sha256', $running['state'])]);

        self::assertSame(1, $this->cleanUp());

        self::assertSame([(int)$this->interactionRow($current['state'])['uid'], (int)$this->interactionRow($running['state'])['uid']], array_map(intval(...), $this->connection(InteractionStore::INTERACTIONS)->select(['uid'], InteractionStore::INTERACTIONS, [], [], ['uid' => 'ASC'])->fetchFirstColumn()));
    }

    /**
     * Runs the clean-up command.
     *
     * @return int the number of deleted interactions
     */
    private function cleanUp(): int
    {
        $tester = new CommandTester($this->get(CleanUpFormInteractionsCommand::class));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertMatchesRegularExpression('/^(\d+) abandoned submission\(s\) ended, (\d+) expired interaction\(s\) deleted\.$/', trim($tester->getDisplay()));
        preg_match('/^(\d+) abandoned submission\(s\) ended, (\d+) expired interaction\(s\) deleted\.$/', trim($tester->getDisplay()), $matches);

        return (int)($matches[1] ?? 0) + (int)($matches[2] ?? 0);
    }

    /**
     * @param list<string> $effects
     */
    private function claimForeign(string $state, string $requestId, int $leaseUntil, int $deadline, array $effects): void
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

    private function selectForm(int $uid, string $form): void
    {
        $row = $this->connection('tt_content')->select(['pi_flexform'], 'tt_content', ['uid' => $uid])->fetchOne();
        $this->connection('tt_content')->update('tt_content', ['pi_flexform' => str_replace('contact.form.yaml', $form . '.form.yaml', (string)$row)], ['uid' => $uid]);
    }
}
