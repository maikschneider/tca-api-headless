<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use TYPO3\CMS\Core\Messaging\FlashMessage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\FlashMessageFinisher;

/**
 * The flash message finisher for forms of the API: it builds its message
 * natively, but the message is answered in the completion instead of being
 * stored in the session for the next plugin that shows flash messages.
 *
 * @internal
 */
final class ApiFlashMessageFinisher extends FlashMessageFinisher
{
    private readonly CollectedFlashMessages $collected;

    private ?FlashMessage $message = null;

    public function __construct()
    {
        $this->collected = new CollectedFlashMessages();
    }

    public static function of(FlashMessageFinisher $finisher): self
    {
        $delegate = GeneralUtility::makeInstance(self::class);
        $delegate->setFinisherIdentifier($finisher->finisherIdentifier);
        $delegate->setOptions($finisher->options);
        // After the container injected the shared service.
        $delegate->injectFlashMessageService($delegate->collected);

        return $delegate;
    }

    /**
     * The message of the last run, as the native flash messages show it: title
     * and message as plain text.
     *
     * @return array{title: string|null, message: string, severity: 'notice'|'info'|'ok'|'warning'|'error'}|null
     */
    public function result(): ?array
    {
        if ($this->message === null) {
            return null;
        }
        $title = $this->message->getTitle();

        return [
            'title' => $title === '' ? null : $title,
            'message' => $this->message->getMessage(),
            'severity' => strtolower($this->message->getSeverity()->name),
        ];
    }

    protected function executeInternal()
    {
        $this->message = null;
        parent::executeInternal();
        $messages = $this->collected->take();
        $this->message = $messages === [] ? null : end($messages);

        return null;
    }
}
