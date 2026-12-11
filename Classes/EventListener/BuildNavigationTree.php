<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\EventListener;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Event\AfterOperationEvent;
use MaikSchneider\TcaApiHeadless\Composition\PageDelivery;
use MaikSchneider\TcaApiHeadless\Composition\RecordReader;
use MaikSchneider\TcaApiHeadless\Navigation\NavigationQuery;
use MaikSchneider\TcaApiHeadless\Navigation\PageTree;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use MaikSchneider\TcaApiHeadless\Routing\PageTargets;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Adds the absolute URL and the subpages to a headless_navigation show
 * response, down to the NavigationQuery depth below the requested page:
 * {url, current, active, hasSubpages, children: [{…, url, current, active,
 * hasSubpages, children: […]}]}, read like a frontend menu (see PageTree).
 * Link pages and shortcuts also get their target, see PageTargets; the targets
 * of the whole tree are resolved together. hasSubpages doesn't depend on the
 * depth: on the last level, it is whether a deeper tree would list children.
 *
 * Given the page the visitor is on, entries are current and active like the
 * CUR and ACT states of a frontend menu: the page itself is current, it and
 * its ancestors are active, and so is a shortcut leading to one of them. Only
 * a page this resource delivers counts.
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
        private PageDelivery $pageDelivery,
        private RecordReader $recordReader,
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
        $page = reset($rootline) ?: ['uid' => $pageUid];
        $isLeading = PageTargets::leadsElsewhere($page);
        $config = $event->getConfig();
        $depth = NavigationQuery::depth($request, $site);
        $spacers = NavigationQuery::spacers($site);
        $levels = $this->pageTree->levels($config, [$pageUid], $depth, $request, $site, $language, $spacers);
        // Whether the pages of the last level (the page itself at depth 0) have subpages takes one more read, for all of them.
        $lastLevel = match (true) {
            $depth < 1 => [$pageUid],
            \count($levels) === $depth => array_keys(array_replace([], ...array_values($levels[$depth - 1]))),
            default => [],
        };
        $withSubpages = $lastLevel !== [] ? $this->pageTree->withSubpages($config, $lastLevel, $request, $site, $language, $spacers) : [];

        $leading = $isLeading ? [$page] : [];
        foreach ($levels as $nodes) {
            foreach (array_merge(...array_values($nodes)) as [$row]) {
                if (PageTargets::leadsElsewhere($row)) {
                    $leading[] = $row;
                }
            }
        }
        $targets = $leading !== [] ? $this->pageTargets->resolve($leading, PageTree::linkableTypes($config), $request, $site, $language) : [];
        $activeUids = $this->activeUids($config, $request);

        $data['url'] = $this->frontendBase->pageUrl($pageUid, $site, $language, $request);
        if ($isLeading) {
            $data['target'] = $targets[$pageUid] ?? null;
        }
        $data = self::withState($data, $page, $targets[$pageUid] ?? null, $activeUids);
        $data['hasSubpages'] = $levels !== [] ? ($levels[0][$pageUid] ?? []) !== [] : isset($withSubpages[$pageUid]);
        $data['children'] = $this->children($levels, 0, $pageUid, $targets, $activeUids, $withSubpages);
        $event->setData($data);
    }

    /**
     * @param Levels $levels
     * @param array<int, array{uid: ?int, url: string}|null> $targets
     * @param list<int> $activeUids
     * @param array<int, true> $withSubpages the pages of the last level that have subpages
     * @return list<array<string, mixed>>
     */
    private function children(array $levels, int $level, int $parentUid, array $targets, array $activeUids, array $withSubpages): array
    {
        $children = [];
        foreach ($levels[$level][$parentUid] ?? [] as $uid => [$row, $node]) {
            if (PageTargets::leadsElsewhere($row)) {
                $node['target'] = $targets[$uid] ?? null;
            }
            $node = self::withState($node, $row, $targets[$uid] ?? null, $activeUids);
            $node['hasSubpages'] = isset($levels[$level + 1]) ? ($levels[$level + 1][$uid] ?? []) !== [] : isset($withSubpages[$uid]);
            $node['children'] = $this->children($levels, $level + 1, $uid, $targets, $activeUids, $withSubpages);
            $children[] = $node;
        }

        return $children;
    }

    /**
     * The current page and its ancestors, the current page first; none
     * without a current page this resource delivers.
     *
     * @return list<int>
     */
    private function activeUids(ApiDefinition $config, ServerRequestInterface $request): array
    {
        $currentUid = NavigationQuery::currentPage($request);
        if ($currentUid === null
            || !$this->pageDelivery->isServedInRequestLanguage($currentUid, $request)
            || $this->recordReader->readByUid($config, [$currentUid], $request, true, PageTree::linkableTypes($config)) === []
        ) {
            return [];
        }

        $rootline = GeneralUtility::makeInstance(RootlineUtility::class, $currentUid)->get();

        return array_values(array_map(static fn (array $page): int => (int)$page['uid'], $rootline));
    }

    /**
     * @param array<string, mixed> $node
     * @param array<string, mixed> $row
     * @param array{uid: ?int, url: string}|null $target
     * @param list<int> $activeUids
     * @return array<string, mixed>
     */
    private static function withState(array $node, array $row, ?array $target, array $activeUids): array
    {
        $uids = [(int)$row['uid']];
        // A frontend menu also marks a shortcut by the page it leads to, but not a link page.
        if ((int)($row['doktype'] ?? 0) === PageRepository::DOKTYPE_SHORTCUT && ($target['uid'] ?? null) !== null) {
            $uids[] = $target['uid'];
        }
        $node['current'] = $activeUids !== [] && \in_array($activeUids[0], $uids, true);
        $node['active'] = array_intersect($uids, $activeUids) !== [];

        return $node;
    }
}
