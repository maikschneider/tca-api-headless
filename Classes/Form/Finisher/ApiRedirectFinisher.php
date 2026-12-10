<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Form\Domain\Finishers\RedirectFinisher;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * The redirect finisher of TYPO3 13 for forms of the API: the native one
 * builds its URL from $GLOBALS['TSFE'], which an API request doesn't have.
 * Builds it from the request's content object like TYPO3 14 does.
 *
 * @internal
 */
final class ApiRedirectFinisher extends RedirectFinisher
{
    public static function of(RedirectFinisher $finisher): self
    {
        $delegate = GeneralUtility::makeInstance(self::class);
        $delegate->setFinisherIdentifier($finisher->finisherIdentifier);
        $delegate->setOptions($finisher->options);

        return $delegate;
    }

    protected function redirect(int $pageUid, string $additionalParameters, string $fragment, int $statusCode): never
    {
        $contentObject = $this->finisherContext->getRequest()->getAttribute('currentContentObject');
        if (!$contentObject instanceof ContentObjectRenderer) {
            throw new \LogicException('The form request has no content object to build the redirect with.', 1796050311);
        }
        $redirectUri = $contentObject->createUrl([
            'parameter' => $pageUid,
            'additionalParams' => $additionalParameters,
            'section' => $fragment,
        ]);
        $this->redirectToUri($redirectUri, $statusCode);
    }
}
