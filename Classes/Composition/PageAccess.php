<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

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
 * for all pages together, plus one for their translations.
 */
final readonly class PageAccess
{
    /** The fields a page translation brings along. */
    private const TRANSLATED_FIELDS = ['hidden' => true, 'starttime' => true, 'endtime' => true, 'fe_group' => true];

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
    public function filter(array $pageIds, int $languageId): array
    {
        $pages = $this->withAncestors($pageIds);
        if ($languageId > 0 && $pages !== []) {
            $pages = $this->withTranslations($pages, $languageId);
        }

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
     * @param non-empty-array<int, array<string, mixed>> $pages
     * @return array<int, array<string, mixed>> $pages with the visibility and groups of their translation
     */
    private function withTranslations(array $pages, int $languageId): array
    {
        $queryBuilder = $this->queryBuilder();
        $translations = $queryBuilder
            ->select('l10n_parent', ...array_keys(self::TRANSLATED_FIELDS))
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in('l10n_parent', $queryBuilder->createNamedParameter(array_keys($pages), Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        foreach ($translations as $translation) {
            $uid = (int)$translation['l10n_parent'];
            $pages[$uid] = array_intersect_key($translation, self::TRANSLATED_FIELDS) + $pages[$uid];
        }

        return $pages;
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
