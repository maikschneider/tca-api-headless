<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use TYPO3\CMS\Backend\Routing\Event\AfterPagePreviewUriGeneratedEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Routing\InvalidRouteArgumentsException;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * The backend's "View" of a page opens it on the frontend base of its site,
 * query parameters included, also in a workspace. Sites without a frontend
 * base keep the URL.
 *
 * @internal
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
        try {
            $site = $this->siteFinder->getSiteByPageId($event->getPageId());
        } catch (SiteNotFoundException) {
            return;
        }
        if ($this->frontendBase->origin($site) === null) {
            return;
        }

        $url = (string)$event->getPreviewUri();
        // In a workspace, EXT:workspaces points "View" at its preview module, which shows the TYPO3 frontend.
        if ((int)$event->getContext()->getPropertyFromAspect('workspace', 'id', 0) !== 0) {
            $url = $this->pageUrl($event, $site);
            if ($url === null) {
                return;
            }
        }

        $event->setPreviewUri(new Uri($this->frontendBase->move($url, $site)));
    }

    /**
     * The URL of the page as core builds it outside a workspace, or null if
     * the router can't build one.
     */
    private function pageUrl(AfterPagePreviewUriGeneratedEvent $event, Site $site): ?string
    {
        $parameters = $event->getAdditionalQueryParameters();
        try {
            if ($event->getLanguageId() > 0) {
                $parameters['_language'] = $site->getLanguageById($event->getLanguageId());
            }

            return (string)$site->getRouter($event->getContext())->generateUri($event->getPageId(), $parameters, $event->getSection(), RouterInterface::ABSOLUTE_URL);
        } catch (\InvalidArgumentException|InvalidRouteArgumentsException) {
            return null;
        }
    }
}
