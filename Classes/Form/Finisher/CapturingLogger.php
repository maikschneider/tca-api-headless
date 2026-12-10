<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use TYPO3\CMS\Form\Domain\Finishers\Exception\FinisherException;

/**
 * Forwards to the finisher's logger and keeps the FinisherException a v14
 * finisher logs: AbstractFinisher::execute() catches it there and cancels the
 * chain instead of throwing it.
 *
 * @internal
 */
final class CapturingLogger implements LoggerInterface
{
    use LoggerTrait;

    public ?FinisherException $finisherException = null;

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    /**
     * @param array<array-key, mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if (($context['exception'] ?? null) instanceof FinisherException) {
            $this->finisherException = $context['exception'];
        }
        $this->logger->log($level, $message, $context);
    }
}
