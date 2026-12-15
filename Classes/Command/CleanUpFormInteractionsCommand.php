<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Command;

use MaikSchneider\TcaApiHeadless\Form\ExtFormInteractionAdapter;
use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use MaikSchneider\TcaApiHeadless\Form\Upload\FormUploads;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Ends abandoned form runs, deletes expired form interactions with the files
 * of their uploads still in the quarantine, and the folders in the
 * quarantine that no interaction owns. Meant to run every few minutes, e.g.
 * as a scheduler task.
 *
 * @internal
 */
#[AsCommand(
    name: 'tca-api-headless:forms:clean-up',
    description: 'Ends abandoned form submissions as failed, deletes expired form interactions and orphaned uploads.',
)]
final class CleanUpFormInteractionsCommand extends Command
{
    /** Where the time of the last clean-up is kept in the registry. */
    public const REGISTRY = ['tca_api_headless', 'formsCleanUp'];

    public function __construct(
        private readonly ExtFormInteractionAdapter $adapter,
        private readonly InteractionStore $store,
        private readonly FormUploads $formUploads,
        private readonly SiteFinder $siteFinder,
        private readonly Registry $registry,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = time();
        $reaped = $this->adapter->reap($now);
        $removed = $this->store->removeExpired($now, function (array $interaction): void {
            if ($interaction['quarantine'] !== '') {
                $this->formUploads->discard((string)$interaction['quarantine'], (string)$interaction['upload_seed']);
            }
        });
        $owned = array_map($this->formUploads->folderName(...), $this->store->uploadSeeds());
        $quarantines = [];
        foreach ($this->siteFinder->getAllSites() as $site) {
            $quarantines[] = $this->formUploads->quarantine($site);
        }
        $swept = 0;
        // A request can still store a file in the folder of an interaction that just expired.
        foreach (array_unique(array_filter($quarantines)) as $quarantine) {
            $swept += $this->formUploads->sweep($quarantine, $owned, $now - InteractionStore::DEADLINE);
        }
        $this->registry->set(self::REGISTRY[0], self::REGISTRY[1], $now);
        $this->logger->info('Form clean-up: {reaped} abandoned submission(s) ended, {removed} expired interaction(s) deleted, {swept} orphaned upload folder(s) deleted', ['reaped' => $reaped, 'removed' => $removed, 'swept' => $swept]);
        $output->writeln(sprintf('%d abandoned submission(s) ended, %d expired interaction(s) deleted, %d orphaned upload folder(s) deleted.', $reaped, $removed, $swept));

        return Command::SUCCESS;
    }
}
