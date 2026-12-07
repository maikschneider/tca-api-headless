<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use TYPO3\CMS\Backend\Routing\Event\AfterPagePreviewUriGeneratedEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The backend's "View" of a page opens it on the frontend base of its site,
 * query parameters included. Sites without a frontend base keep the URL.
 */
#[AsEventListener('tca-api-headless/move-view-links-to-frontend-base')]
final readonly class MoveViewLinksToFrontendBase
{
    public function __construct(
        private SiteFinder $siteFinder,
        private FrontendBase $frontendBase,
    ) {
    }

    public function __invoke(AfterPagePreviewUriGeneratedEvent $event): void
    {
        // In a workspace, EXT:workspaces points "View" at its preview module in the backend.
        if ((int)$event->getContext()->getPropertyFromAspect('workspace', 'id', 0) !== 0) {
            return;
        }

        try {
            $site = $this->siteFinder->getSiteByPageId($event->getPageId());
        } catch (SiteNotFoundException) {
            return;
        }

        $event->setPreviewUri(new Uri($this->frontendBase->move((string)$event->getPreviewUri(), $site)));
    }
}
