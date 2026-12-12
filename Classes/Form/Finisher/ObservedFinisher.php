<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use MaikSchneider\TcaApiHeadless\Form\FormSupport;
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
        // What the API answers never holds a password: a placeholder of one resolves empty there.
        $passwords = $this->observation->isAnswered($this->identifier) ? self::hidePasswords($finisherContext) : [];
        try {
            $output = $this->finisher->execute($finisherContext);
        } catch (\Throwable $exception) {
            $this->observation->threw($record, $exception);
            throw $exception;
        } finally {
            foreach ($passwords as $identifier => $value) {
                $finisherContext->getFormRuntime()->getFormState()?->setFormValue($identifier, $value);
            }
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
     * Empties the values of the password fields in the form state.
     *
     * @return array<string, mixed> the values by identifier, to put back
     */
    private static function hidePasswords(FinisherContext $finisherContext): array
    {
        $runtime = $finisherContext->getFormRuntime();
        $state = $runtime->getFormState();
        $passwords = [];
        foreach ($runtime->getFormDefinition()->getRenderablesRecursively() as $renderable) {
            if ($state !== null && \in_array($renderable->getType(), FormSupport::SECRETS, true)) {
                $passwords[$renderable->getIdentifier()] = $state->getFormValue($renderable->getIdentifier());
                $state->setFormValue($renderable->getIdentifier(), '');
            }
        }

        return $passwords;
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
