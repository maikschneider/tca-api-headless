<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use Psr\Log\LoggerAwareInterface;
use TYPO3\CMS\Core\Log\LogManager;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;
use TYPO3\CMS\Form\Domain\Finishers\FinisherInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * Runs one native finisher instance and records what happened to the shared
 * FinisherContext, and the result the API answers of the run. The
 * native loop of FormRuntime, the instance's options,
 * variables and execute() stay untouched; only a finisher whose message,
 * target or result the API answers runs without the values of password fields.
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
        $restore = self::hidePasswords($finisherContext, $this->observation->isAnswered($this->identifier) ? FormSupport::SECRETS : []);
        try {
            $output = $this->finisher->execute($finisherContext);
        } catch (\Throwable $exception) {
            $this->observation->threw($record, $exception, !$wasCancelled && $finisherContext->isCancelled());
            throw $exception;
        } finally {
            $restore();
        }
        $enabled = $this->finisher->isEnabled();
        $cancelled = !$wasCancelled && $finisherContext->isCancelled();
        $finisherException = $logger?->finisherException !== null;
        $this->observation->returned(
            $record,
            $enabled,
            $cancelled,
            $finisherException,
            $this->finisher instanceof ApiConfirmationFinisher ? $this->finisher->getMessage() : null,
            $this->finisher instanceof ApiConfirmationFinisher ? $this->finisher->getContentElementUid() : null,
        );
        // After the run counts with its effect: a failing adapter is no failure of the finisher.
        if ($enabled && !$finisherException) {
            $this->observation->answer($record, $finisherContext, $this->finisher instanceof ApiFlashMessageFinisher ? $this->finisher->result() : null);
        }

        return $output;
    }

    /**
     * Empties the fields of the given types in the form state and in the
     * arguments of the request, the two places a placeholder reads values from.
     *
     * @param list<string> $types
     * @return \Closure(): void puts them back
     */
    private static function hidePasswords(FinisherContext $finisherContext, array $types): \Closure
    {
        $runtime = $finisherContext->getFormRuntime();
        $state = $runtime->getFormState();
        $request = $runtime->getRequest();
        $arguments = $request->getArguments();
        $values = [];
        foreach ($runtime->getFormDefinition()->getRenderablesRecursively() as $renderable) {
            if (!\in_array($renderable->getType(), $types, true)) {
                continue;
            }
            $identifier = $renderable->getIdentifier();
            $values[$identifier] = $state?->getFormValue($identifier);
            $state?->setFormValue($identifier, '');
            if (ArrayUtility::isValidPath($arguments, $identifier, '.')) {
                $arguments = ArrayUtility::setValueByPath($arguments, $identifier, '', '.');
            }
        }
        // FormRuntime offers no way to replace its request.
        $property = new \ReflectionProperty(FormRuntime::class, 'request');
        $property->setValue($runtime, $request->withArguments($arguments));

        return static function () use ($runtime, $state, $request, $values, $property): void {
            foreach ($values as $identifier => $value) {
                $state?->setFormValue($identifier, $value);
            }
            $property->setValue($runtime, $request);
        };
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
