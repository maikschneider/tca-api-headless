<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Command;

use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Registry;

/**
 * Prints how many form interactions are in which state and when the clean-up
 * last ran, and fails when a counter is above its threshold: a check for any
 * monitor. Prints counters only, nothing of an interaction.
 *
 * @internal
 */
#[AsCommand(
    name: 'tca-api-headless:forms:health',
    description: 'Prints form interaction counters and the last clean-up; exits 1 when one is above its threshold.',
)]
final class FormHealthCommand extends Command
{
    private const COUNTERS = [
        'active' => 'Active interactions (accepting submissions)',
        'processing' => 'Submissions running their finishers',
        'orphaned' => 'Submissions past their lease or deadline the clean-up has not ended yet',
        'completed' => 'Completed submissions kept for retries',
        'failed' => 'Failed submissions kept for retries',
        'expired' => 'Expired interactions the clean-up has not deleted yet',
    ];

    public function __construct(
        private readonly InteractionStore $store,
        private readonly Registry $registry,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        foreach (self::COUNTERS as $counter => $description) {
            $this->addOption('max-' . $counter, null, InputOption::VALUE_REQUIRED, $description . ', at most', $counter === 'orphaned' ? '0' : null);
        }
        $this->addOption('max-clean-up-age', null, InputOption::VALUE_REQUIRED, 'Seconds since the last clean-up, at most', '900');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = time();
        $values = $this->store->counters($now);
        $lastCleanUp = $this->registry->get(CleanUpFormInteractionsCommand::REGISTRY[0], CleanUpFormInteractionsCommand::REGISTRY[1]);
        $age = \is_int($lastCleanUp) ? $now - $lastCleanUp : null;

        $exceeded = [];
        foreach ($values as $counter => $value) {
            $max = self::threshold($input, 'max-' . $counter);
            $output->writeln(sprintf('%s: %d', $counter, $value));
            if ($max !== null && $value > $max) {
                $exceeded[] = sprintf('%s %d is above %d', $counter, $value, $max);
            }
        }
        $output->writeln('clean-up: ' . ($age === null ? 'never' : $age . ' seconds ago'));
        $maxAge = self::threshold($input, 'max-clean-up-age');
        if ($maxAge !== null && ($age === null || $age > $maxAge)) {
            $exceeded[] = $age === null ? 'the clean-up never ran' : sprintf('the clean-up ran %d seconds ago, more than %d', $age, $maxAge);
        }

        foreach ($exceeded as $problem) {
            $output->writeln('FAILED: ' . $problem);
        }

        return $exceeded === [] ? Command::SUCCESS : Command::FAILURE;
    }

    private static function threshold(InputInterface $input, string $option): ?int
    {
        $value = $input->getOption($option);
        if ($value === null || $value === '') {
            return null;
        }
        if (!\is_string($value) || preg_match('/^\d+\z/', $value) !== 1) {
            throw new \InvalidArgumentException(sprintf('--%s must be a number of 0 or more.', $option), 1797360001);
        }

        return (int)$value;
    }
}
