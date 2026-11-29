<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;

/**
 * The pages whose records a visitor may see: the page itself visible and
 * granted to the user's groups, and every ancestor that extends to subpages
 * as well, like a page request checks its rootline. Reads one query per tree
 * level for all pages together.
 */
final readonly class PageAccess
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private Context $context,
        private PageVisibility $pageVisibility,
    ) {
    }

    /**
     * @param list<int> $pageIds
     * @return list<int> the accessible ones of $pageIds
     */
    public function filter(array $pageIds): array
    {
        $pages = $this->withAncestors($pageIds);

        return array_values(array_filter($pageIds, function (int $pageId) use ($pages): bool {
            $page = $pages[$pageId] ?? null;
            if ($page === null || !$this->pageVisibility->isVisible($page)) {
                return false;
            }
            $visited = [$pageId => true];
            while (($page = $pages[(int)$page['pid']] ?? null) !== null && !isset($visited[(int)$page['uid']])) {
                $visited[(int)$page['uid']] = true;
                if ($page['extendToSubpages'] && !$this->pageVisibility->isVisible($page)) {
                    return false;
                }
            }

            return true;
        }));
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
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
            $queryBuilder->getRestrictions()
                ->removeAll()
                ->add(new DeletedRestriction())
                ->add(new WorkspaceRestriction((int)$this->context->getPropertyFromAspect('workspace', 'id', 0)));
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
}
