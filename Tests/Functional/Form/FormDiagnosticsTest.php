<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Command\CleanUpFormInteractionsCommand;
use MaikSchneider\TcaApiHeadless\Command\FormHealthCommand;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LogLevel;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\CMS\Core\Registry;

/**
 * Operators see the state of form interactions through the health command
 * and the log of this extension, and neither tells anything an attacker or a
 * support person could use to act on an interaction or learn what was sent.
 */
final class FormDiagnosticsTest extends AbstractFormTestCase
{
    private const LOG = '/var/www/html/var/forms-diagnostics-test.log';

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['LOG']['MaikSchneider']['TcaApiHeadless']['writerConfiguration'] = [
            LogLevel::DEBUG => [FileWriter::class => ['logFile' => self::LOG]],
        ];
        parent::setUp();
        // Truncated, not deleted: the writer may still hold the file open from an earlier test.
        file_put_contents(self::LOG, '');
    }

    #[Test]
    public function theHealthCommandCountsInteractionsByState(): void
    {
        $this->begin(1600);
        $this->claimForeign($this->begin(1600)['state'], 'running', time() + 30, time() + 60, []);
        $this->claimForeign($this->begin(1600)['state'], 'abandoned', time() - 1, time() + 60, []);
        $this->uncached($this->submit($this->begin(1600), self::CONTACT_VALUES), 200);
        $this->uncached($this->submit($this->begin(1612), ['name' => 'Jane']), 500);
        $expired = $this->begin(1600);
        $this->connection(InteractionStore::INTERACTIONS)->update(InteractionStore::INTERACTIONS, ['expires' => time() - 1], ['handle' => hash('sha256', $expired['state'])]);

        [$status, $display] = $this->health();

        self::assertSame(Command::FAILURE, $status);
        self::assertSame([
            'active: 1',
            'processing: 1',
            'orphaned: 1',
            'completed: 1',
            'failed: 1',
            'expired: 1',
            'clean-up: never',
            'FAILED: orphaned 1 is above 0',
            'FAILED: the clean-up never ran',
        ], $display);

        $this->cleanUp();
        [$status, $display] = $this->health();

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame(['active: 1', 'processing: 1', 'orphaned: 0', 'completed: 1', 'failed: 2', 'expired: 0'], \array_slice($display, 0, 6));
        self::assertMatchesRegularExpression('/^clean-up: [0-2] seconds ago$/', $display[6]);
        self::assertCount(7, $display);
    }

    #[Test]
    public function theThresholdsAreConfigurable(): void
    {
        $this->begin(1600);
        $this->cleanUp();

        self::assertSame([Command::FAILURE, 'FAILED: active 1 is above 0'], $this->lastLine(['--max-active' => '0']));
        self::assertSame(Command::SUCCESS, $this->health(['--max-active' => '1'])[0]);

        $this->claimForeign($this->begin(1600)['state'], 'abandoned', time() - 1, time() + 60, []);
        self::assertSame(Command::FAILURE, $this->health()[0], 'an orphaned run fails by default');
        self::assertSame(Command::SUCCESS, $this->health(['--max-orphaned' => ''])[0], 'an empty threshold is no limit');

        $this->get(Registry::class)->set(CleanUpFormInteractionsCommand::REGISTRY[0], CleanUpFormInteractionsCommand::REGISTRY[1], time() - 1000);
        self::assertSame([Command::FAILURE, 'FAILED: the clean-up ran 1000 seconds ago, more than 900'], $this->lastLine(['--max-orphaned' => '1']));
        self::assertSame(Command::SUCCESS, $this->health(['--max-orphaned' => '1', '--max-clean-up-age' => '1800'])[0]);

        $this->expectExceptionCode(1797360001);
        $this->health(['--max-failed' => '-1']);
    }

    #[Test]
    public function failuresAreLoggedWithoutAnythingOfTheSubmission(): void
    {
        $failing = $this->begin(1612);
        $this->uncached($this->submit($failing, ['name' => 'Jane Secretname'], 'secret-request-1'), 500);
        $abandoned = $this->begin(1600);
        $this->claimForeign($abandoned['state'], 'secret-request-2', time() - 1, time() + 60, ['SaveToDatabase']);
        $failed = $this->interactionRow($failing['state']);
        $this->cleanUp();
        $health = implode("\n", $this->health()[1]);
        $log = (string)file_get_contents(self::LOG);

        $secrets = [
            $failing['state'],
            $abandoned['state'],
            hash('sha256', $failing['state']),
            hash('sha256', $abandoned['state']),
            'secret-request',
            'Secretname',
            (string)$failed['owner'],
            (string)$failed['fingerprint'],
            'foreign-owner',
        ];
        foreach ($secrets as $secret) {
            self::assertNotSame('', $secret);
            self::assertStringNotContainsString($secret, $log);
            self::assertStringNotContainsString($secret, $health);
        }

        $context = '"form":1612,"site":"main","language":0,"code":"finisher_error","outcome":"none","exceptionClass":"RuntimeException","exceptionCode":1796050401';
        self::assertStringContainsString('[ERROR]', $log);
        self::assertStringContainsString('Form interaction ' . $failed['uid'] . ' failed: finisher_error, outcome none - {"interaction":' . $failed['uid'] . ',' . $context . '}', $log);
        $orphaned = $this->interactionRow($abandoned['state'])['uid'];
        self::assertStringContainsString('Form interaction ' . $orphaned . ' failed: processing_orphaned, outcome partial - {"interaction":' . $orphaned . ',"form":1600,"site":"main","language":0,"code":"processing_orphaned","outcome":"partial"}', $log);
        self::assertStringContainsString('Form clean-up: 1 abandoned submission(s) ended, 0 expired interaction(s) deleted', $log);
    }

    #[Test]
    public function aFinisherExceptionIsLoggedByItsClassOnEveryCore(): void
    {
        // TYPO3 14 catches it in the finisher and only logs it; TYPO3 13 throws it.
        $this->uncached($this->submit($this->begin(1611), ['name' => 'Jane']), 500);

        self::assertStringContainsString('"code":"finisher_exception","outcome":"unknown","exceptionClass":"TYPO3\\\\CMS\\\\Form\\\\Domain\\\\Finishers\\\\Exception\\\\FinisherException"', (string)file_get_contents(self::LOG));
    }

    /**
     * @param array<string, string> $options
     * @return array{int, list<string>} the exit code and the lines printed
     */
    private function health(array $options = []): array
    {
        $tester = new CommandTester($this->get(FormHealthCommand::class));
        $status = $tester->execute($options);

        return [$status, explode("\n", trim($tester->getDisplay()))];
    }

    /**
     * @param array<string, string> $options
     * @return array{int, string}
     */
    private function lastLine(array $options): array
    {
        [$status, $lines] = $this->health($options);

        return [$status, (string)end($lines)];
    }
}
