<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * The breadcrumb trail of a page: the rootline from the site root down to
 * the page, in the request language.
 *
 * Like a rootline menu with includeNotInMenu, it keeps pages hidden in menus
 * and leaves out hidden, scheduled and access-restricted pages, pages
 * unavailable in the request language, folders, spacers and backend user
 * sections. The rootline is the one the page handler has read already, and
 * the router caches what it reads, so a second trail of a page costs no query.
 *
 * @internal
 */
final readonly class Breadcrumbs
{
    private const EXCLUDED_DOKTYPES = [
        PageRepository::DOKTYPE_BE_USER_SECTION,
        PageRepository::DOKTYPE_SPACER,
        PageRepository::DOKTYPE_SYSFOLDER,
    ];

    public function __construct(
        private PageRepository $pageRepository,
        private PageVisibility $pageVisibility,
        private FrontendBase $frontendBase,
    ) {
    }

    /**
     * @return list<array{uid: int, title: string, nav_title: string, url: string, doktype: int}>
     */
    public function trail(int $pageUid, Site $site, SiteLanguage $language, ServerRequestInterface $request): array
    {
        $languageAspect = LanguageAspectFactory::createFromSiteLanguage($language);
        $trail = [];
        // The rootline starts with the page and ends with the root of the page tree.
        foreach (GeneralUtility::makeInstance(RootlineUtility::class, $pageUid)->get() as $page) {
            if (!\in_array((int)$page['doktype'], self::EXCLUDED_DOKTYPES, true)
                && $this->pageVisibility->isVisible($page)
                && $this->pageRepository->isPageSuitableForLanguage($page, $languageAspect)
            ) {
                $trail[] = [
                    'uid' => (int)$page['uid'],
                    'title' => (string)$page['title'],
                    'nav_title' => (string)($page['nav_title'] ?? ''),
                    'url' => $this->frontendBase->pageUrl($page, $site, $language, $request),
                    'doktype' => (int)$page['doktype'],
                ];
            }
            if ((int)$page['uid'] === $site->getRootPageId()) {
                break;
            }
        }

        return array_reverse($trail);
    }
}
