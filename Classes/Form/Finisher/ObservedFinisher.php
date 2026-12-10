<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use Psr\Log\LoggerAwareInterface;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;
use TYPO3\CMS\Form\Domain\Finishers\FinisherInterface;

/**
 * Runs one native finisher instance and records what happened to the shared
 * FinisherContext. The native loop of FormRuntime, the instance's options,
 * variables and execute() stay untouched.
 *
 * @internal
 */
final readonly class ObservedFinisher implements FinisherInterface
{
    public function __construct(
        private FinisherInterface $finisher,
        private string $identifier,
        private FinisherObservation $observation,
    ) {
    }

    public function execute(FinisherContext $finisherContext)
    {
        $record = $this->observation->started($this->identifier);
        $logger = null;
        if ($this->finisher instanceof LoggerAwareInterface) {
            $logger = new CapturingLogger(GeneralUtility::makeInstance(LogManager::class)->getLogger($this->finisher::class));
            $this->finisher->setLogger($logger);
        }
        $wasCancelled = $finisherContext->isCancelled();
        try {
            $output = $this->finisher->execute($finisherContext);
        } catch (\Throwable $exception) {
            $this->observation->threw($record, $exception);
            throw $exception;
        }
        $this->observation->returned(
            $record,
            $this->finisher->isEnabled(),
            !$wasCancelled && $finisherContext->isCancelled(),
            $logger?->finisherException !== null,
            \is_string($output) ? $output : '',
        );

        return $output;
    }

    /**
     * FormRuntime's condition resolver reads the current finisher's identifier through this.
     */
    public function getFinisherIdentifier(): string
    {
        return $this->identifier;
    }

    public function setFinisherIdentifier(string $finisherIdentifier): void
    {
        $this->finisher->setFinisherIdentifier($finisherIdentifier);
    }

    /**
     * @param array<string, mixed> $options
     */
    public function setOptions(array $options): void
    {
        $this->finisher->setOptions($options);
    }

    public function setOption(string $optionName, $optionValue): void
    {
        $this->finisher->setOption($optionName, $optionValue);
    }

    public function isEnabled(): bool
    {
        return $this->finisher->isEnabled();
    }
}
