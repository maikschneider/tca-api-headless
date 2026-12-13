<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\ConfirmationFinisher;

/**
 * The confirmation finisher for forms of the API: a confirmation that shows
 * a content element doesn't render it through TypoScript, it only keeps
 * which one; the API composes it like page content. Any other confirmation
 * renders its message natively.
 *
 * @internal
 */
final class ApiConfirmationFinisher extends ConfirmationFinisher
{
    private mixed $contentElementUid = null;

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

    protected function executeInternal(): string
    {
        $contentElementUid = $this->parseOption('contentElementUid');
        // Like the native finisher: any uid that is not empty replaces the message.
        if (empty($contentElementUid)) {
            $this->contentElementUid = null;

            return parent::executeInternal();
        }
        $this->contentElementUid = $contentElementUid;

        return '';
    }
}
