<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Navigation\NavigationDepth;
use MaikSchneider\TcaApiHeadless\Navigation\PageTree;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use MaikSchneider\TcaApiHeadless\Routing\PageTargets;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Adds the absolute URL and the subpages to a headless_navigation show
 * response, down to the NavigationDepth levels below the requested page:
 * {url, children: [{…, url, children: […]}]}, read like a frontend menu (see
 * PageTree). Link pages and shortcuts also get their target, see PageTargets;
 * the targets of the whole tree are resolved together.
 *
 * @phpstan-import-type Levels from PageTree
 *
 * @internal
 */
#[AsEventListener('tca-api-headless/build-navigation-tree')]
final readonly class BuildNavigationTree
{
    public const RESOURCE = 'headless_navigation';

    public function __construct(
        private PageTree $pageTree,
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
        $levels = $this->pageTree->levels($event->getConfig(), [$pageUid], NavigationDepth::levels($request, $site), $request, $site, $language);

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
     * @param Levels $levels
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
}
