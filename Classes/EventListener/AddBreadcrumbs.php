<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Composition\PageVisibility;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Adds the breadcrumb trail to a headless_pages show response: the rootline
 * from the site root down to the page, in the request language,
 * [{uid, title, nav_title, url, doktype}].
 *
 * Like a rootline menu with includeNotInMenu, it keeps pages hidden in menus
 * and leaves out hidden, scheduled and access-restricted pages, pages
 * unavailable in the request language, folders, spacers and backend user
 * sections. The rootline is the one the page handler has read already.
 */
#[AsEventListener('tca-api-headless/add-breadcrumbs')]
final readonly class AddBreadcrumbs
{
    private const EXCLUDED_DOKTYPES = [
        PageRepository::DOKTYPE_BE_USER_SECTION,
        PageRepository::DOKTYPE_SPACER,
        PageRepository::DOKTYPE_SYSFOLDER,
    ];

    public function __construct(
        private PageRepository $pageRepository,
        private PageVisibility $pageVisibility,
    ) {
    }

    public function __invoke(AfterOperationEvent $event): void
    {
        $request = $event->getRequest();
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if ($event->getOperation() !== 'show' || $event->getConfig()->resourceName !== 'headless_pages' || !$site instanceof Site || !$language instanceof SiteLanguage) {
            return;
        }

        $data = $event->getData();
        $data['breadcrumbs'] = $this->trail((int)$data['uid'], $site, $language);
        $event->setData($data);
    }

    /**
     * @return list<array{uid: int, title: string, nav_title: string, url: string, doktype: int}>
     */
    private function trail(int $pageUid, Site $site, SiteLanguage $language): array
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
                    // The router takes a page row in the request language as it is, without reading the page again.
                    'url' => (string)$site->getRouter()->generateUri($page, ['_language' => $language], '', RouterInterface::ABSOLUTE_URL),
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
