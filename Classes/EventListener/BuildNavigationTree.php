<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Composition\RecordReader;
use MaikSchneider\TcaApiHeadless\Navigation\NavigationDepth;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use MaikSchneider\TcaApiHeadless\Routing\PageTargets;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\LanguageAspect;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Adds the absolute URL and the subpages to a headless_navigation show
 * response, down to the NavigationDepth levels below the requested page:
 * {url, children: [{…, url, children: […]}]}. Link pages and shortcuts also
 * get their target, see PageTargets.
 *
 * The tree is read breadth-first with one read per level, the targets of its
 * link pages and shortcuts all together. Like a frontend menu, it leaves out
 * pages hidden in menus, pages unavailable in the request language and the
 * page trees of other sites, with their subpages.
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/build-navigation-tree')]
final readonly class BuildNavigationTree
{
    public const RESOURCE = 'headless_navigation';

    public function __construct(
        private RecordReader $recordReader,
        private PageRepository $pageRepository,
        private SiteFinder $siteFinder,
        private FrontendBase $frontendBase,
        private PageTargets $pageTargets,
    ) {
    }

    public function __invoke(AfterOperationEvent $event): void
    {
        $request = $event->getRequest();
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if ($event->getOperation() !== 'show' || $event->getConfig()->resourceName !== self::RESOURCE || !$site instanceof Site || !$language instanceof SiteLanguage) {
            return;
        }

        $data = $event->getData();
        $pageUid = (int)$data['uid'];
        // The rootline the page handler has read starts with the page in the request language.
        $rootline = GeneralUtility::makeInstance(RootlineUtility::class, $pageUid)->get();
        $page = reset($rootline);
        $isLeading = $page !== false && PageTargets::leadsElsewhere($page);
        $levels = $this->levels($pageUid, $event->getConfig(), $request, $site, $language);

        $leading = $isLeading ? [$page] : [];
        foreach ($levels as $nodes) {
            foreach (array_merge(...array_values($nodes)) as [$row]) {
                if (PageTargets::leadsElsewhere($row)) {
                    $leading[] = $row;
                }
            }
        }
        $targets = $leading !== [] ? $this->pageTargets->resolve($leading, $event->getConfig()->recordTypes, $request, $site, $language) : [];

        $data['url'] = $this->frontendBase->pageUrl($pageUid, $site, $language, $request);
        if ($isLeading) {
            $data['target'] = $targets[$pageUid] ?? null;
        }
        $data['children'] = $this->children($levels, 0, $pageUid, $targets);
        $event->setData($data);
    }

    /**
     * The subpages per level, by parent uid, then by their own uid: the raw row
     * and the navigation entry with its URL.
     *
     * @return list<array<int, array<int, array{array<string, mixed>, array<string, mixed>}>>>
     */
    private function levels(int $pageUid, ApiDefinition $config, ServerRequestInterface $request, Site $site, SiteLanguage $language): array
    {
        $depth = NavigationDepth::levels($request, $site);
        $languageAspect = LanguageAspectFactory::createFromSiteLanguage($language);
        $otherSiteRoots = $this->otherSiteRoots($site);

        $levels = [];
        $parentUids = [$pageUid];
        while (\count($levels) < $depth && $parentUids !== []) {
            $nodes = [];
            foreach ($this->recordReader->readByPid($config, $parentUids, $request) as [$row, $node]) {
                if (!$this->isInMenu($row, $languageAspect) || isset($otherSiteRoots[(int)$row['uid']])) {
                    continue;
                }
                $node['url'] = $this->frontendBase->pageUrl($row, $site, $language, $request);
                $nodes[(int)$row['pid']][(int)$row['uid']] = [$row, $node];
            }
            $levels[] = $nodes;
            $parentUids = array_keys(array_replace([], ...array_values($nodes)));
        }

        return $levels;
    }

    /**
     * @param list<array<int, array<int, array{array<string, mixed>, array<string, mixed>}>>> $levels
     * @param array<int, array{uid: ?int, url: string}|null> $targets
     * @return list<array<string, mixed>>
     */
    private function children(array $levels, int $level, int $parentUid, array $targets): array
    {
        $children = [];
        foreach ($levels[$level][$parentUid] ?? [] as $uid => [$row, $node]) {
            if (PageTargets::leadsElsewhere($row)) {
                $node['target'] = $targets[$uid] ?? null;
            }
            $node['children'] = $this->children($levels, $level + 1, $uid, $targets);
            $children[] = $node;
        }

        return $children;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function isInMenu(array $row, LanguageAspect $languageAspect): bool
    {
        return !($row['nav_hide'] ?? false) && $this->pageRepository->isPageSuitableForLanguage($row, $languageAspect);
    }

    /**
     * @return array<int, true>
     */
    private function otherSiteRoots(Site $site): array
    {
        $roots = [];
        foreach ($this->siteFinder->getAllSites() as $otherSite) {
            if ($otherSite->getIdentifier() !== $site->getIdentifier()) {
                $roots[$otherSite->getRootPageId()] = true;
            }
        }

        return $roots;
    }
}
