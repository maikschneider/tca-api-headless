<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\Composition\PageDelivery;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Error\Http\PageNotFoundException;
use TYPO3\CMS\Core\Exception\Page\RootLineException;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\LinkHandling\Exception\UnknownLinkHandlerException;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Resource\Exception\InvalidPathException;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Adds where a shortcut page leads to a headless_pages show response:
 * shortcut {uid, url}, resolved like the frontend resolves the page in the
 * request language before it redirects, or null when the requesting site
 * doesn't deliver the target. Other pages get no shortcut.
 */
#[AsEventListener('tca-api-headless/add-shortcut-target')]
final readonly class AddShortcutTarget
{
    public function __construct(
        private PageRepository $pageRepository,
        private PageDelivery $pageDelivery,
        private FrontendBase $frontendBase,
        private CacheDependencies $cacheDependencies,
        private TypoLinkCodecService $typoLinkCodec,
        private LinkService $linkService,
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
        // The rootline the page handler has read starts with the page in the request language.
        $rootline = GeneralUtility::makeInstance(RootlineUtility::class, (int)$data['uid'])->get();
        $page = reset($rootline);
        if ($page === false || (int)$page['doktype'] !== PageRepository::DOKTYPE_SHORTCUT) {
            return;
        }
        $data['shortcut'] = $this->target($page, $event->getConfig()->recordTypes, $request, $site, $language);
        $event->setData($data);
    }

    /**
     * @param array<string, mixed> $page
     * @param list<string>|null $recordTypes the doktypes the page resource delivers
     * @return array{uid: int, url: string}|null
     */
    private function target(array $page, ?array $recordTypes, ServerRequestInterface $request, Site $site, SiteLanguage $language): ?array
    {
        $this->expireWithChain($page);
        try {
            // 13.4 resolves random subpages only on request, like its frontend does; 14.3 has no such mode
            // and takes a group check flag as second argument instead.
            $target = (new Typo3Version())->getMajorVersion() < 14
                ? $this->pageRepository->resolveShortcutPage($page, true)
                : $this->pageRepository->resolveShortcutPage($page);
        } catch (PageNotFoundException|RootLineException) {
            return null;
        } catch (\RuntimeException $exception) {
            // 13.4 reports shortcuts leading to each other with a plain runtime exception.
            if ($exception->getCode() !== 1294587212) {
                throw $exception;
            }
            return null;
        }
        $targetUid = (int)$target['uid'];
        if (($recordTypes !== null && !\in_array((string)$target['doktype'], $recordTypes, true))
            || !$this->pageRepository->isPageSuitableForLanguage($target, LanguageAspectFactory::createFromSiteLanguage($language))
            || !$this->pageDelivery->isDeliverable($targetUid, $request)
        ) {
            return null;
        }

        return [
            'uid' => $targetUid,
            'url' => $this->frontendBase->pageUrl($target, $site, $language, $request),
        ];
    }

    /**
     * A cached response expires when a page the shortcut can lead to starts or
     * ends: for every shortcut of the chain, the selected page, the subpages
     * or the parent page it leads to. A shortcut can lead to a subpage that is
     * a shortcut itself, so the chain follows every visible one; TYPO3 14 also
     * follows link pages to another page.
     *
     * @param array<string, mixed> $page
     */
    private function expireWithChain(array $page): void
    {
        if (!$this->cacheDependencies->isCollecting()) {
            return;
        }

        $hops = [PageRepository::DOKTYPE_SHORTCUT];
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            $hops[] = PageRepository::DOKTYPE_LINK;
        }
        $visited = [];
        $pending = [$page];
        while (($page = array_shift($pending)) !== null) {
            if ($page === [] || !\in_array((int)$page['doktype'], $hops, true) || isset($visited[(int)$page['uid']])) {
                continue;
            }
            $visited[(int)$page['uid']] = true;
            if ((int)$page['doktype'] === PageRepository::DOKTYPE_LINK) {
                $linked = $this->linkedPage($page);
                $this->cacheDependencies->expireWithPages($linked > 0 ? [$linked] : []);
                $pending[] = $linked > 0 ? $this->pageRepository->getPage_noCheck($linked) : [];
                continue;
            }
            $selected = (int)$page['shortcut'];
            $base = $selected ?: (int)$page['uid'];

            switch ((int)$page['shortcut_mode']) {
                case PageRepository::SHORTCUT_MODE_NONE:
                    $this->cacheDependencies->expireWithPages($selected > 0 ? [$selected] : []);
                    $pending[] = $selected > 0 ? $this->pageRepository->getPage_noCheck($selected) : [];
                    break;
                case PageRepository::SHORTCUT_MODE_PARENT_PAGE:
                    $parent = (int)($this->pageRepository->getPage_noCheck($base)['pid'] ?? 0);
                    $this->cacheDependencies->expireWithPages(array_values(array_filter([$base, $parent])));
                    $pending[] = $parent > 0 ? $this->pageRepository->getPage_noCheck($parent) : [];
                    break;
                default:
                    $this->cacheDependencies->expireWithPages([], [$base]);
                    // Translations may have another doktype: the loop checks the overlaid subpages.
                    array_push($pending, ...array_values($this->pageRepository->getMenu($base, '*', 'sorting', '', false)));
            }
        }
    }

    /**
     * @param array<string, mixed> $page a link page
     * @return int the uid of the page it links to, 0 for other targets
     */
    private function linkedPage(array $page): int
    {
        $url = $this->typoLinkCodec->decode((string)($page['link'] ?? ''))['url'];
        if ($url === '') {
            return 0;
        }
        try {
            $target = $this->linkService->resolve($url);
        } catch (UnknownLinkHandlerException|InvalidPathException) {
            return 0;
        }

        return ($target['type'] ?? '') === LinkService::TYPE_PAGE ? (int)($target['pageuid'] ?? 0) : 0;
    }
}
