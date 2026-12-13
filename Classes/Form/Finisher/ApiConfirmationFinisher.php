<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\ConfirmationFinisher;

/**
 * The confirmation finisher for forms of the API: it renders nothing, it only
 * keeps its message, resolved like the native finisher resolves it, or the
 * content element it shows instead; the API answers the message as Portable
 * Text and composes the content element like page content.
 *
 * @internal
 */
final class ApiConfirmationFinisher extends ConfirmationFinisher
{
    private mixed $contentElementUid = null;

    private ?string $message = null;

    public static function of(ConfirmationFinisher $finisher): self
    {
        $delegate = GeneralUtility::makeInstance(self::class);
        $delegate->setFinisherIdentifier($finisher->finisherIdentifier);
        $delegate->setOptions($finisher->options);

        return $delegate;
    }

    /**
     * The contentElementUid of the last run, as configured; null if it showed its message.
     */
    public function getContentElementUid(): mixed
    {
        return $this->contentElementUid;
    }

    /**
     * The message of the last run, as the native template gets it; null if it showed a content element.
     */
    public function getMessage(): ?string
    {
        return $this->message;
    }

    protected function executeInternal(): string
    {
        $contentElementUid = $this->parseOption('contentElementUid');
        // Like the native finisher: any uid that is not empty replaces the message.
        if (!empty($contentElementUid)) {
            $this->contentElementUid = $contentElementUid;
            $this->message = null;

            return '';
        }
        $this->contentElementUid = null;
        // Like the native finisher: TYPO3 14 resolves placeholders to display values.
        $message = (new Typo3Version())->getMajorVersion() >= 14
            // @phpstan-ignore method.notFound (a method of TYPO3 14)
            ? $this->parseOptionAsDisplayValue('message')
            : $this->parseOption('message');
        $this->message = \is_string($message) ? $message : '';

        return '';
    }
}
