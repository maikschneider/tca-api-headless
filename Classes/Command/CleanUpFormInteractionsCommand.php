<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Command;

use MaikSchneider\TcaApiHeadless\Form\ExtFormInteractionAdapter;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Ends abandoned form runs and deletes expired form interactions. Meant to
 * run every few minutes, e.g. as a scheduler task.
 *
 * @internal
 */
#[AsCommand(
    name: 'tca-api-headless:forms:clean-up',
    description: 'Ends abandoned form submissions as failed and deletes expired form interactions.',
)]
final class CleanUpFormInteractionsCommand extends Command
{
    public function __construct(
        private readonly ExtFormInteractionAdapter $adapter,
        private readonly InteractionStore $store,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = time();
        $reaped = $this->adapter->reap($now);
        $removed = $this->store->removeExpired($now);
        $output->writeln(sprintf('%d abandoned submission(s) ended, %d expired interaction(s) deleted.', $reaped, $removed));

        return Command::SUCCESS;
    }
}
