<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Whether the requesting site delivers a page: only the site whose page tree
 * it belongs to, and only like the frontend would: to the frontend user groups
 * of the page and of the ancestors that extend to subpages, and not below a
 * hidden or scheduled ancestor that extends to subpages. The page's own
 * visibility is left to the read of the page.
 */
final readonly class PageDelivery
{
    public function __construct(
        private SiteFinder $siteFinder,
        private PageVisibility $pageVisibility,
    ) {
    }

    public function isDeliverable(int $pageUid, ServerRequestInterface $request): bool
    {
        return $this->belongsToRequestSite($pageUid, $request)
            && $this->isVisibleThroughAncestors($pageUid);
    }

    private function belongsToRequestSite(int $pageUid, ServerRequestInterface $request): bool
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof SiteInterface) {
            return false;
        }

        try {
            return $this->siteFinder->getSiteByPageId($pageUid)->getIdentifier() === $site->getIdentifier();
        } catch (SiteNotFoundException) {
            return false;
        }
    }

    private function isVisibleThroughAncestors(int $pageUid): bool
    {
        foreach (GeneralUtility::makeInstance(RootlineUtility::class, $pageUid)->get() as $page) {
            if ((int)$page['uid'] === $pageUid) {
                if (!$this->pageVisibility->isGranted($page)) {
                    return false;
                }
            } elseif (($page['extendToSubpages'] ?? false) && !$this->pageVisibility->isVisible($page)) {
                return false;
            }
        }

        return true;
    }
}
