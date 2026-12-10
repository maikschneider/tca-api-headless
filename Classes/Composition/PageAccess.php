<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;

/**
 * The pages whose records a visitor may see: the page itself visible and
 * granted to the user's groups, and every ancestor that extends to subpages
 * as well, like a page request checks its rootline. In another language the
 * translation of a page restricts it further. Reads one query per tree level
 * for all pages together, plus one for their translations. A cached response
 * expires when one of these pages or translations starts or ends.
 *
 * @internal
 */
final readonly class PageAccess
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
        private PageVisibility $pageVisibility,
        private CacheDependencies $cacheDependencies,
    ) {
    }

    /**
     * @param list<int> $pageIds
     * @return list<int> the accessible ones of $pageIds
     */
    public function filter(array $pageIds, int $languageId): array
    {
        return array_keys($this->rootlines($pageIds, $languageId));
    }

    /**
     * @param list<int> $pageIds
     * @return array<int, non-empty-list<int>> the uids of the rootline, from the page up, of the accessible ones of $pageIds
     */
    public function rootlines(array $pageIds, int $languageId): array
    {
        $pages = $this->withAncestors($pageIds);
        $this->cacheDependencies->expireWithPages(array_keys($pages));
        $translations = $languageId > 0 && $pages !== [] ? $this->translations(array_keys($pages), $languageId) : [];
        // A page and its translation restrict access together.
        $isVisible = fn (array $page): bool => $this->pageVisibility->isVisible($page)
            && (!isset($translations[(int)$page['uid']]) || $this->pageVisibility->isVisible($translations[(int)$page['uid']]));

        $rootlines = [];
        foreach ($pageIds as $pageId) {
            $page = $pages[$pageId] ?? null;
            if ($page === null || !$isVisible($page)) {
                continue;
            }
            $rootline = [$pageId];
            while (($page = $pages[(int)$page['pid']] ?? null) !== null && !\in_array((int)$page['uid'], $rootline, true)) {
                $rootline[] = (int)$page['uid'];
                if ($page['extendToSubpages'] && !$isVisible($page)) {
                    continue 2;
                }
            }
            $rootlines[$pageId] = $rootline;
        }

        return $rootlines;
    }

    /**
     * @param list<int> $pageIds
     * @return array<int, array<string, mixed>> page rows by uid, the pages and all their ancestors
     */
    private function withAncestors(array $pageIds): array
    {
        $pages = [];
        $pending = $pageIds;
        while ($pending !== []) {
            $queryBuilder = $this->queryBuilder();
            $rows = $queryBuilder
                ->select('uid', 'pid', 'hidden', 'starttime', 'endtime', 'fe_group', 'extendToSubpages')
                ->from('pages')
                ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($pending, Connection::PARAM_INT_ARRAY)))
                ->executeQuery()
                ->fetchAllAssociative();

            $pending = [];
            foreach ($rows as $row) {
                $pages[(int)$row['uid']] = $row;
                $parent = (int)$row['pid'];
                if ($parent > 0) {
                    $pending[$parent] = $parent;
                }
            }
            $pending = array_values(array_diff_key($pending, $pages));
        }

        return $pages;
    }

    /**
     * @param non-empty-list<int> $pageIds
     * @return array<int, array<string, mixed>> visibility and groups of the translations by default page uid
     */
    private function translations(array $pageIds, int $languageId): array
    {
        $queryBuilder = $this->queryBuilder();
        $rows = $queryBuilder
            ->select('l10n_parent', 'hidden', 'starttime', 'endtime', 'fe_group')
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in('l10n_parent', $queryBuilder->createNamedParameter($pageIds, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        return array_column($rows, null, 'l10n_parent');
    }

    private function queryBuilder(): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction((int)$this->context->getPropertyFromAspect('workspace', 'id', 0)));

        return $queryBuilder;
    }
}
