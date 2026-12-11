<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\EventListener\BuildNavigationTree;
use MaikSchneider\TcaApiHeadless\Navigation\PageTree;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use MaikSchneider\TcaApiHeadless\Routing\PageTargets;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Category\Collection\CategoryCollection;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The menus of the core menu content types, selected like the data
 * processors of fluid_styled_content select them, without TypoScript:
 *
 * - menu_pages: the selected pages; menu_subpages, menu_abstract (with the
 *   abstract): their subpages; menu_sitemap_pages: their subpages 7 levels
 *   deep; menu_sitemap: the site's pages 7 levels deep
 * - menu_section: the selected pages, menu_section_pages: their subpages,
 *   each with the content elements marked for section menus
 * - menu_recently_updated: up to 10 of the selected pages and their subpages
 *   changed in the last 7 days, the latest first
 * - menu_related_pages: up to 10 pages of the site sharing a keyword with the
 *   selected page, by title
 * - menu_categorized_pages, menu_categorized_content: the pages or the content
 *   elements of the site in the selected categories
 *
 * Without selected pages, the current page is selected (for a section menu,
 * the page it shows the content of). Like a frontend menu, a menu leaves out
 * pages hidden in menus (except the current page of a section menu), pages
 * unavailable in the request language, and pages a visitor cannot open:
 * hidden or access restricted, also through their ancestors, or of another
 * site. Pages are read like the navigation (see PageTree), content elements
 * in the language of the page's content.
 *
 * @phpstan-import-type Levels from PageTree
 *
 * @internal
 */
final readonly class ContentMenus
{
    /** The items of a menu: menu item schema by content type. */
    public const TYPES = [
        'menu_abstract' => self::ABSTRACT_PAGES,
        'menu_categorized_content' => self::CONTENT,
        'menu_categorized_pages' => self::PAGES,
        'menu_pages' => self::PAGES,
        'menu_recently_updated' => self::PAGES,
        'menu_related_pages' => self::PAGES,
        'menu_section' => self::SECTION_PAGES,
        'menu_section_pages' => self::SECTION_PAGES,
        'menu_sitemap' => self::SITEMAP_PAGES,
        'menu_sitemap_pages' => self::SITEMAP_PAGES,
        'menu_subpages' => self::PAGES,
    ];

    public const PAGES = 'Page';
    public const ABSTRACT_PAGES = 'AbstractPage';
    public const SECTION_PAGES = 'SectionPage';
    public const SITEMAP_PAGES = 'SitemapPage';
    public const CONTENT = 'Content';
    public const SECTION = 'Section';
    public const TARGET = 'Target';

    /** Levels of a sitemap, as fluid_styled_content configures them. */
    public const SITEMAP_LEVELS = 7;

    /** Age and number of recently updated and related pages, as fluid_styled_content and HMENU configure them. */
    public const RECENT_DAYS = 7;
    public const MAX_ITEMS = 10;

    /** Levels HMENU searches for recently updated and related pages. */
    private const SEARCH_LEVELS = 20;

    /** Levels fluid_styled_content searches for categorized content. */
    private const CONTENT_LEVELS = 99;

    private const EXCLUDED_DOKTYPES = [PageRepository::DOKTYPE_BE_USER_SECTION, PageRepository::DOKTYPE_SYSFOLDER];

    public function __construct(
        private ApiRegistry $apiRegistry,
        private RecordReader $recordReader,
        private PageTree $pageTree,
        private PageAccess $pageAccess,
        private PageTargets $pageTargets,
        private FrontendBase $frontendBase,
        private CacheDependencies $cacheDependencies,
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {
    }

    public static function isMenu(string $cType): bool
    {
        return isset(self::TYPES[$cType]);
    }

    /**
     * @param array<int, array<string, mixed>> $rows menu content elements in the request language, by key
     * @param int $pageUid the page they are shown on
     * @param int|null $contentLanguageId the language of free mode the page's content is read in, null when content is overlaid
     * @return array<int, list<array<string, mixed>>> their menus, by key
     */
    public function read(array $rows, int $pageUid, ?int $contentLanguageId, ServerRequestInterface $request): array
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        $navigation = $this->apiRegistry->get(BuildNavigationTree::RESOURCE);
        $catalog = $this->apiRegistry->get(PageContentReader::RESOURCE);
        if ($rows === [] || !$site instanceof Site || !$language instanceof SiteLanguage || $navigation === null || $catalog === null) {
            return array_map(static fn (): array => [], $rows);
        }
        $scope = new MenuScope($request, $site, $language, $navigation, self::contentDefinition($catalog), $pageUid, $contentLanguageId);

        $menus = [];
        foreach ($rows as $key => $row) {
            $type = (string)($row['CType'] ?? '');
            $selected = self::selectedPages($row);
            $menus[$key] = match ($type) {
                'menu_pages' => $this->pageItems(self::PAGES, $this->listed($selected ?: [$pageUid], $scope), [], false, $scope),
                'menu_section' => $this->sectionMenu($selected, $scope),
                'menu_subpages', 'menu_abstract', 'menu_section_pages' => $this->directory(self::TYPES[$type], $selected ?: [$pageUid], 1, $scope),
                'menu_sitemap_pages' => $this->directory(self::SITEMAP_PAGES, $selected ?: [$pageUid], self::SITEMAP_LEVELS, $scope),
                'menu_sitemap' => $this->directory(self::SITEMAP_PAGES, [$site->getRootPageId()], self::SITEMAP_LEVELS, $scope),
                'menu_recently_updated' => $this->pageItems(self::PAGES, $this->recentlyUpdated($selected ?: [$pageUid], $scope), [], false, $scope),
                'menu_related_pages' => $this->pageItems(self::PAGES, $this->related($selected[0] ?? $pageUid, $scope), [], false, $scope),
                'menu_categorized_pages' => $this->pageItems(self::PAGES, $this->categorizedPages($row, $scope), [], false, $scope),
                'menu_categorized_content' => $this->categorizedContent($row, $scope),
                default => [],
            };
        }

        return $menus;
    }

    /**
     * The OpenAPI schemas of the menu items and their targets, by the name
     * they are added to $prefix with.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function schemas(string $prefix): array
    {
        $reference = static fn (string $kind): array => ['$ref' => '#/components/schemas/' . $prefix . $kind];
        $page = [
            'type' => 'object',
            'properties' => [
                'uid' => ['type' => 'integer'],
                'title' => ['type' => 'string'],
                'nav_title' => ['type' => 'string', 'description' => 'Title in menus, the title when empty.'],
                'doktype' => ['type' => 'integer'],
                'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL of the page in the request language.'],
                'target' => PageTargets::property($prefix . self::TARGET),
            ],
            'required' => ['uid', 'title', 'nav_title', 'doktype', 'url'],
            'additionalProperties' => false,
        ];
        $with = static fn (string $description, string $property, array $schema): array => array_replace_recursive($page, [
            'description' => $description,
            'properties' => [$property => $schema],
            'required' => [...$page['required'], $property],
        ]);
        $content = [
            'uid' => ['type' => 'integer'],
            'CType' => ['type' => 'string'],
            'header' => ['type' => 'string'],
        ];

        return [
            self::PAGES => ['description' => 'A page of a menu.'] + $page,
            self::ABSTRACT_PAGES => $with('A page of a menu with its abstract.', 'abstract', ['type' => 'string']),
            self::SITEMAP_PAGES => $with('A page of a sitemap with its subpages.', 'children', [
                'type' => 'array',
                'description' => 'Subpages shown in menus, in their order in the page tree.',
                'items' => $reference(self::SITEMAP_PAGES),
            ]),
            self::SECTION_PAGES => $with('A page of a section menu with its sections.', 'sections', [
                'type' => 'array',
                'description' => 'Content elements of the page marked for section menus, in their order.',
                'items' => $reference(self::SECTION),
            ]),
            self::SECTION => [
                'type' => 'object',
                'description' => 'A content element of a section menu: link it as #c<uid> on its page.',
                'properties' => $content,
                'required' => array_keys($content),
                'additionalProperties' => false,
            ],
            self::CONTENT => [
                'type' => 'object',
                'description' => 'A content element of a categorized content menu.',
                'properties' => $content + ['url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL of the page the content element is on.']],
                'required' => [...array_keys($content), 'url'],
                'additionalProperties' => false,
            ],
            self::TARGET => PageTargets::schema(),
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @return list<int>
     */
    private static function selectedPages(array $row): array
    {
        $uids = [];
        foreach (GeneralUtility::trimExplode(',', (string)($row['pages'] ?? ''), true) as $reference) {
            if (preg_match('/^(?:pages_)?([1-9]\d*)$/', $reference, $matches) === 1) {
                $uids[] = (int)$matches[1];
            }
        }

        return array_values(array_unique($uids));
    }

    /**
     * A section menu without selected pages shows the current page, or the
     * page whose content the current page shows, even when hidden in menus.
     *
     * @param list<int> $selected
     * @return list<array<string, mixed>>
     */
    private function sectionMenu(array $selected, MenuScope $scope): array
    {
        if ($selected !== []) {
            return $this->pageItems(self::SECTION_PAGES, $this->listed($selected, $scope), [], false, $scope);
        }
        $page = $this->listed([$scope->pageUid], $scope)[0] ?? [];
        $contentFrom = (int)($page['content_from_pid'] ?? 0);
        $pages = $contentFrom > 0 ? $this->listed([$contentFrom], $scope) : ($page !== [] ? [$page] : []);

        return $this->pageItems(self::SECTION_PAGES, $pages, [], true, $scope);
    }

    /**
     * Subpages of the selected pages, in the order of the selection and the page tree.
     *
     * @param list<int> $parentUids
     * @return list<array<string, mixed>>
     */
    private function directory(string $kind, array $parentUids, int $depth, MenuScope $scope): array
    {
        $levels = $this->pageTree->levels($scope->navigation, $parentUids, $depth, $scope->request, $scope->site, $scope->language);
        $rows = [];
        foreach ($parentUids as $parentUid) {
            foreach ($levels[0][$parentUid] ?? [] as [$row]) {
                $rows[] = $row;
            }
        }

        return $this->pageItems($kind, $rows, $levels, false, $scope);
    }

    /**
     * Pages in the order of $uids.
     *
     * @param list<int> $uids
     * @return list<array<string, mixed>>
     */
    private function listed(array $uids, MenuScope $scope): array
    {
        $rows = [];
        foreach ($this->recordReader->readByUid($scope->navigation, $uids, $scope->request, true, PageTree::linkableTypes($scope->navigation)) as [$row]) {
            $rows[(int)$row['uid']] = $row;
        }
        $ordered = [];
        foreach ($uids as $uid) {
            if (isset($rows[$uid])) {
                $ordered[] = $rows[$uid];
            }
        }

        return $ordered;
    }

    /**
     * Like HMENU special = updated with a maxAge of 7 days.
     *
     * @param list<int> $parentUids
     * @return list<array<string, mixed>>
     */
    private function recentlyUpdated(array $parentUids, MenuScope $scope): array
    {
        $pageRepository = $this->pageRepository();
        $excluded = array_keys($this->pageTree->otherSiteRoots($scope->site));
        $uids = [];
        foreach ($parentUids as $parentUid) {
            $uids = [...$uids, $parentUid, ...$pageRepository->getDescendantPageIdsRecursive($parentUid, self::SEARCH_LEVELS - 1, -1, $excluded)];
        }
        $maxAge = self::RECENT_DAYS * 86400;
        $pages = $pageRepository->getMenuForPages(
            array_values(array_unique($uids)),
            '*',
            'SYS_LASTCHANGED DESC',
            sprintf(
                'SYS_LASTCHANGED >= 0 AND SYS_LASTCHANGED > %d AND nav_hide = 0 AND no_search = 0 AND doktype NOT IN (%s)',
                $this->now() - $maxAge,
                implode(',', self::EXCLUDED_DOKTYPES),
            ),
        );

        $this->cacheDependencies->expireWithTable('pages');
        // A page leaves the menu when its last change gets older than the age of the menu.
        $changes = array_map(static fn (array $page): int => (int)$page['SYS_LASTCHANGED'], $pages);
        $this->cacheDependencies->expireAt($changes !== [] ? min($changes) + $maxAge : null);

        return $this->listed(\array_slice(array_map(intval(...), array_column($pages, 'uid')), 0, self::MAX_ITEMS), $scope);
    }

    /**
     * Like HMENU special = keywords from the site root, sorted by title.
     *
     * @return list<array<string, mixed>>
     */
    private function related(int $pageUid, MenuScope $scope): array
    {
        $this->cacheDependencies->expireWithTable('pages');
        $keywords = preg_split('/[,;\n]/', (string)($this->listed([$pageUid], $scope)[0]['keywords'] ?? '')) ?: [];
        $keywords = array_values(array_filter(array_map(trim(...), $keywords), static fn (string $keyword): bool => $keyword !== ''));
        if ($keywords === []) {
            return [];
        }

        $rootUid = $scope->site->getRootPageId();
        $uids = [$rootUid, ...$this->pageRepository()->getDescendantPageIdsRecursive($rootUid, self::SEARCH_LEVELS - 1, -1, array_keys($this->pageTree->otherSiteRoots($scope->site)))];
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class, $this->context));
        // Like HMENU, the keywords of the page in the request language match those of the default language.
        $matches = array_map(
            static fn (string $keyword): string => $queryBuilder->expr()->like('keywords', $queryBuilder->createNamedParameter('%' . $queryBuilder->escapeLikeWildcards($keyword) . '%')),
            $keywords,
        );
        $related = $queryBuilder
            ->select('uid')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->neq('uid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->or(...$matches),
                $queryBuilder->expr()->notIn('doktype', $queryBuilder->createNamedParameter(self::EXCLUDED_DOKTYPES, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('nav_hide', 0),
                $queryBuilder->expr()->eq('no_search', 0),
            )
            ->orderBy('title')
            ->setMaxResults(self::MAX_ITEMS)
            ->executeQuery()
            ->fetchFirstColumn();

        return $this->listed(array_map(intval(...), $related), $scope);
    }

    /**
     * Like HMENU special = categories, sorted by title.
     *
     * @param array<string, mixed> $row
     * @return list<array<string, mixed>>
     */
    private function categorizedPages(array $row, MenuScope $scope): array
    {
        $uids = [];
        foreach (GeneralUtility::intExplode(',', (string)($row['selected_categories'] ?? ''), true) as $category) {
            foreach (CategoryCollection::load($category, true, 'pages', (string)($row['category_field'] ?? '')) as $page) {
                $uids[(int)$page['uid']] = (int)$page['uid'];
            }
        }

        $pages = $this->listed(array_values($uids), $scope);
        usort($pages, static fn (array $a, array $b): int => strnatcasecmp((string)$a['title'], (string)$b['title']));

        return $pages;
    }

    /**
     * Like fluid_styled_content's database query of menu_categorized_content:
     * the content elements in the selected categories stored in the site,
     * by their sorting, linked to their page.
     *
     * @param array<string, mixed> $row
     * @return list<array<string, mixed>>
     */
    private function categorizedContent(array $row, MenuScope $scope): array
    {
        $categories = GeneralUtility::intExplode(',', (string)($row['selected_categories'] ?? ''), true);
        if ($categories === []) {
            return [];
        }

        // Content enters the menu also when a page of the site starts, or by an edit of any content.
        $this->cacheDependencies->expireWithTable('pages');
        $this->cacheDependencies->addTag('tt_content');
        $rootUid = $scope->site->getRootPageId();
        $pageUids = [$rootUid, ...$this->pageRepository()->getDescendantPageIdsRecursive($rootUid, self::CONTENT_LEVELS, 0, array_keys($this->pageTree->otherSiteRoots($scope->site)))];
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction((int)$this->context->getPropertyFromAspect('workspace', 'id', 0)));
        $candidates = $queryBuilder
            ->select('content.uid', 'content.pid')
            ->from('tt_content', 'content')
            ->join('content', 'sys_category_record_mm', 'mm', $queryBuilder->expr()->eq('mm.uid_foreign', $queryBuilder->quoteIdentifier('content.uid')))
            ->where(
                $queryBuilder->expr()->in('mm.uid_local', $queryBuilder->createNamedParameter($categories, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('mm.tablenames', $queryBuilder->createNamedParameter('tt_content')),
                $queryBuilder->expr()->eq('mm.fieldname', $queryBuilder->createNamedParameter((string)($row['category_field'] ?? ''))),
                $queryBuilder->expr()->in('content.pid', $queryBuilder->createNamedParameter($pageUids, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->in('content.sys_language_uid', $queryBuilder->createNamedParameter([$scope->contentLanguageId ?? 0, -1], Connection::PARAM_INT_ARRAY)),
            )
            ->executeQuery()
            ->fetchAllAssociative();
        $pidByUid = array_map(intval(...), array_column($candidates, 'pid', 'uid'));
        if ($pidByUid === []) {
            return [];
        }

        $pages = [];
        foreach ($this->listed(array_values(array_unique($pidByUid)), $scope) as $page) {
            if ($this->pageTree->isInMenu($page, $scope->language, true)) {
                $pages[(int)$page['uid']] = $page;
            }
        }
        $pages = array_intersect_key($pages, array_flip($this->deliverable(array_keys($pages), $scope)));

        $items = [];
        foreach ($this->recordReader->readByUid($scope->content, array_keys($pidByUid), $scope->request, $scope->contentLanguageId === null) as [$content]) {
            $page = $pages[$pidByUid[(int)$content['uid']] ?? 0] ?? null;
            if ($page !== null) {
                $items[] = self::contentItem($content) + ['url' => $this->frontendBase->pageUrl($page, $scope->site, $scope->language, $scope->request)];
            }
        }

        return $items;
    }

    /**
     * @param list<array<string, mixed>> $rows the pages of the menu in the request language, in their order
     * @param Levels $levels the subpages of $rows from the level below them on, for a sitemap
     * @return list<array<string, mixed>>
     */
    private function pageItems(string $kind, array $rows, array $levels, bool $includeNotInMenu, MenuScope $scope): array
    {
        $rows = array_values(array_filter($rows, fn (array $row): bool => $this->pageTree->isInMenu($row, $scope->language, $includeNotInMenu)));
        $deliverable = array_flip($this->deliverable(array_map(static fn (array $row): int => (int)$row['uid'], $rows), $scope));
        $rows = array_values(array_filter($rows, static fn (array $row): bool => isset($deliverable[(int)$row['uid']])));
        if ($rows === []) {
            return [];
        }

        $leading = [];
        foreach ([$rows, ...array_map(static fn (array $nodes): array => array_column(array_merge(...array_values($nodes)), 0), \array_slice($levels, 1))] as $pages) {
            foreach ($pages as $page) {
                if (PageTargets::leadsElsewhere($page)) {
                    $leading[] = $page;
                }
            }
        }
        $targets = $leading !== [] ? $this->pageTargets->resolve($leading, PageTree::linkableTypes($scope->navigation), $scope->request, $scope->site, $scope->language) : [];
        $sections = $kind === self::SECTION_PAGES ? $this->sections($rows, $scope) : [];

        return array_map(fn (array $row): array => $this->pageItem($kind, $row, $levels, 1, $targets, $sections, $scope), $rows);
    }

    /**
     * @param array<string, mixed> $row
     * @param Levels $levels
     * @param array<int, array{uid: ?int, url: string}|null> $targets
     * @param array<int, list<array<string, mixed>>> $sections
     * @return array<string, mixed>
     */
    private function pageItem(string $kind, array $row, array $levels, int $level, array $targets, array $sections, MenuScope $scope): array
    {
        $uid = (int)$row['uid'];
        $item = [
            'uid' => $uid,
            'title' => (string)($row['title'] ?? ''),
            'nav_title' => (string)($row['nav_title'] ?? ''),
            'doktype' => (int)($row['doktype'] ?? 0),
            'url' => $this->frontendBase->pageUrl($row, $scope->site, $scope->language, $scope->request),
        ];
        if (PageTargets::leadsElsewhere($row)) {
            $item['target'] = $targets[$uid] ?? null;
        }

        return $item + match ($kind) {
            self::ABSTRACT_PAGES => ['abstract' => (string)($row['abstract'] ?? '')],
            self::SECTION_PAGES => ['sections' => $sections[$uid] ?? []],
            self::SITEMAP_PAGES => ['children' => array_map(
                fn (array $node): array => $this->pageItem($kind, $node[0], $levels, $level + 1, $targets, $sections, $scope),
                array_values($levels[$level][$uid] ?? []),
            )],
            default => [],
        };
    }

    /**
     * The content elements of the pages marked for section menus, of any
     * type, in the language of the content of the page the menu is shown on.
     *
     * @param list<array<string, mixed>> $pages in the request language
     * @return array<int, list<array<string, mixed>>> by page uid
     */
    private function sections(array $pages, MenuScope $scope): array
    {
        // An overlay may carry the pid of the page translation it is stored on.
        $pageUids = [];
        foreach ($pages as $page) {
            $pageUids[(int)$page['uid']] = (int)$page['uid'];
            if (isset($page['_LOCALIZED_UID'])) {
                $pageUids[(int)$page['_LOCALIZED_UID']] = (int)$page['uid'];
            }
        }

        $sections = [];
        foreach ($this->recordReader->readByPid($scope->content, array_values(array_unique($pageUids)), $scope->request, $scope->contentLanguageId) as [$row]) {
            $pageUid = $pageUids[(int)$row['pid']] ?? null;
            if ($pageUid !== null && (bool)($row['sectionIndex'] ?? false)) {
                $sections[$pageUid][] = self::contentItem($row);
            }
        }

        return $sections;
    }

    /**
     * The pages of $uids a visitor can open on the site: visible and granted,
     * also through the restrictions their ancestors extend to subpages, and
     * not below the root of another site. Their translations are left to the
     * overlay, like in the navigation: a hidden one falls back where the
     * language allows it.
     *
     * @param list<int> $uids
     * @return list<int>
     */
    private function deliverable(array $uids, MenuScope $scope): array
    {
        if ($uids === []) {
            return [];
        }
        $rootUid = $scope->site->getRootPageId();
        $otherSiteRoots = $this->pageTree->otherSiteRoots($scope->site);
        $deliverable = [];
        foreach ($this->pageAccess->rootlines($uids, 0) as $uid => $rootline) {
            foreach ($rootline as $ancestor) {
                if ($ancestor === $rootUid) {
                    $deliverable[] = $uid;
                }
                if ($ancestor === $rootUid || isset($otherSiteRoots[$ancestor])) {
                    break;
                }
            }
        }

        return $deliverable;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{uid: int, CType: string, header: string}
     */
    private static function contentItem(array $row): array
    {
        return ['uid' => (int)$row['uid'], 'CType' => (string)($row['CType'] ?? ''), 'header' => (string)($row['header'] ?? '')];
    }

    private static function contentDefinition(ApiDefinition $catalog): ApiDefinition
    {
        return ApiDefinition::fromArray([
            'general' => [
                'table' => $catalog->table,
                'resourceName' => $catalog->resourceName,
                'resourceType' => $catalog->resourceType . 'Menu',
                'operations' => [],
                'enabledSetting' => $catalog->enabledSetting,
            ],
            'columns' => [
                'CType' => ['groups' => ['show']],
                'header' => ['groups' => ['show']],
            ],
            'cache' => ['enabled' => false],
        ]);
    }

    private function pageRepository(): PageRepository
    {
        return GeneralUtility::makeInstance(PageRepository::class, $this->context);
    }

    private function now(): int
    {
        return (int)$this->context->getPropertyFromAspect('date', 'timestamp');
    }
}
