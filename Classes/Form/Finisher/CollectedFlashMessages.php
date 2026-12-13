<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Messaging\FlashMessageQueue;
use TYPO3\CMS\Core\Messaging\FlashMessageService;

/**
 * The queue of flash messages a FlashMessage finisher of the API adds to: it
 * keeps them for the answer, nothing reaches the session or another plugin.
 *
 * @internal
 */
final class CollectedFlashMessages extends FlashMessageService
{
    /** @var list<FlashMessage> */
    private array $messages = [];

    /**
     * @param string $identifier
     */
    public function getMessageQueueByIdentifier($identifier = FlashMessageQueue::FLASHMESSAGE_QUEUE): FlashMessageQueue
    {
        $collect = function (FlashMessage $message): void {
            $this->messages[] = $message;
        };

        return new class($identifier, $collect) extends FlashMessageQueue {
            /**
             * @param \Closure(FlashMessage): void $collect
             */
            public function __construct(string $identifier, private readonly \Closure $collect)
            {
                parent::__construct($identifier);
            }

            /**
             * @param FlashMessage $message
             */
            public function enqueue($message): void
            {
                ($this->collect)($message);
            }
        };
    }

    /**
     * The messages added since the last call.
     *
     * @return list<FlashMessage>
     */
    public function take(): array
    {
        $messages = $this->messages;
        $this->messages = [];

        return $messages;
    }
}
