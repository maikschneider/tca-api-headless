<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Cache;

use MaikSchneider\TcaApi\Cache\CacheTagCollector;
use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\DataAccess\DataRepository;
use MaikSchneider\TcaApi\Filter\FilterContext;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Records what the cached response of the current request depends on beyond
 * the records TCA API tags itself: cache tags, and the next time one of the
 * records it is built from starts or ends, including records not visible yet.
 * A no-op without a cache miss to collect for.
 *
 * @internal
 */
final readonly class CacheDependencies
{
    public function __construct(
        private CacheTagCollector $cacheTagCollector,
        private DataRepository $dataRepository,
        private ConnectionPool $connectionPool,
        private Context $context,
    ) {
    }

    public function addTag(string $tag): void
    {
        $this->cacheTagCollector->addTag($tag);
    }

    /**
     * Whether the current request collects for a cache miss.
     */
    public function isCollecting(): bool
    {
        return $this->cacheTagCollector->isActive();
    }

    /**
     * Expire with the next start or end of the records DataRepository::findCollection()
     * reads with the same arguments (or findById() when $uid is given).
     *
     * @param array<array{class-string, FilterContext}> $constraints
     */
    public function expireWithRecords(string $table, array $constraints, ApiDefinition $config, ?SiteLanguage $language, ?int $uid = null): void
    {
        if ($this->cacheTagCollector->isActive()) {
            $this->expireAt($this->dataRepository->findNextTimeTransition($table, $constraints, $config, $language, $uid));
        }
    }

    /**
     * Depend on a page the response links to: flushed by an edit of the page or
     * its translations, expired with their next start or end. Its tag marks the
     * page as done for the rest of the request.
     */
    public function dependOnPage(int $uid): void
    {
        $tag = 'pageId_' . $uid;
        if (!$this->cacheTagCollector->isActive() || \in_array($tag, $this->cacheTagCollector->getTags(), true)) {
            return;
        }

        $this->addTag($tag);
        $this->expireWithPages([$uid]);
    }

    /**
     * Expire with the next start or end of the pages $uids, their translations,
     * and the subpages of $parentUids.
     *
     * @param list<int> $uids
     * @param list<int> $parentUids
     */
    public function expireWithPages(array $uids, array $parentUids = []): void
    {
        if (!$this->cacheTagCollector->isActive() || ($uids === [] && $parentUids === [])) {
            return;
        }

        $queryBuilder = $this->queryBuilder('pages');
        $conditions = [];
        if ($uids !== []) {
            $conditions[] = $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY));
            $conditions[] = $queryBuilder->expr()->in('l10n_parent', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY));
        }
        if ($parentUids !== []) {
            $conditions[] = $queryBuilder->expr()->in('pid', $queryBuilder->createNamedParameter($parentUids, Connection::PARAM_INT_ARRAY));
        }
        $queryBuilder->where($queryBuilder->expr()->or(...$conditions));

        $this->expireAt($this->nextTransition($queryBuilder, 'pages'));
    }

    /**
     * Depend on a file and its metadata: the file changes are flushed by TYPO3 14
     * with `frontend.cache.autoTagging`, metadata edits by DataHandler (the
     * translation's on its own). Without a translation in the request language,
     * any new metadata may be the one, so the table's tag stands in for it.
     */
    public function dependOnFile(File $file): void
    {
        if (!$this->cacheTagCollector->isActive()) {
            return;
        }
        $this->addTag('sys_file_' . $file->getUid());
        $metaData = $file->getMetaData()->get();
        foreach (['uid', '_LOCALIZED_UID'] as $key) {
            if ((int)($metaData[$key] ?? 0) > 0) {
                $this->addTag('sys_file_metadata_' . (int)$metaData[$key]);
            }
        }
        if (!isset($metaData['_LOCALIZED_UID']) && (int)$this->context->getPropertyFromAspect('language', 'id', 0) > 0) {
            $this->addTag('sys_file_metadata');
        }
    }

    /**
     * Expire with the next start or end of any record the columns of $config may
     * embed, which TCA API reads without their start and end times. Categories are
     * stored apart from the records they are assigned to, so a category that
     * becomes visible later (shown or translated) reappears by an edit of its table.
     */
    public function dependOnEmbeds(ApiDefinition $config): void
    {
        $tables = [];
        foreach ($config->columns as $name => $column) {
            $fieldConfig = $GLOBALS['TCA'][$config->table]['columns'][$column->column ?? $name]['config'] ?? [];
            if (($fieldConfig['type'] ?? '') === 'category' && $column->embedDepth() > 0) {
                $this->addTag((string)$fieldConfig['foreign_table']);
            }
            $tables = [...$tables, ...self::relatedTables($config->table, $column->column ?? $name, $column->embedDepth())];
        }
        foreach (array_unique($tables) as $table) {
            $this->expireWithTable($table);
        }
    }

    /**
     * Expire with the next start or end of any record of $table.
     */
    public function expireWithTable(string $table): void
    {
        if ($this->cacheTagCollector->isActive()) {
            $this->expireAt($this->nextTransition($this->queryBuilder($table), $table));
        }
    }

    public function expireAt(?int $timestamp): void
    {
        if ($timestamp !== null) {
            $this->cacheTagCollector->limitLifetime($timestamp - $this->now());
        }
    }

    /**
     * Not cache the response, for one that depends on more of the request than the cache key does.
     */
    public function skip(): void
    {
        $this->cacheTagCollector->limitLifetime(0);
    }

    private function nextTransition(QueryBuilder $queryBuilder, string $table): ?int
    {
        $fields = array_filter([
            $GLOBALS['TCA'][$table]['ctrl']['enablecolumns']['starttime'] ?? null,
            $GLOBALS['TCA'][$table]['ctrl']['enablecolumns']['endtime'] ?? null,
        ]);
        if ($fields === []) {
            return null;
        }

        $queryBuilder->from($table);
        foreach (array_values($fields) as $i => $field) {
            $queryBuilder->addSelectLiteral(sprintf(
                'MIN(CASE WHEN %1$s > %2$d THEN %1$s END) AS %3$s',
                $queryBuilder->quoteIdentifier($field),
                $this->now(),
                $queryBuilder->quoteIdentifier('next_' . $i),
            ));
        }
        $transitions = array_filter((array)$queryBuilder->executeQuery()->fetchAssociative(), static fn (mixed $value): bool => $value !== null);

        return $transitions === [] ? null : min(array_map(intval(...), $transitions));
    }

    /**
     * The tables a relation column may embed records of, and down to $depth
     * levels the tables of any relation of these: more than TCA API embeds,
     * never less. Below the column itself, the reverse side of a polymorphic
     * relation (like sys_category.items, which lists every categorized record) is
     * left out: TCA API embeds it only where a resource names it.
     *
     * @return list<string>
     */
    private static function relatedTables(string $table, string $column, int $depth, bool $reverse = true): array
    {
        if ($depth < 1) {
            return [];
        }

        $fieldConfig = $GLOBALS['TCA'][$table]['columns'][$column]['config'] ?? [];
        $related = match ($fieldConfig['type'] ?? '') {
            'group' => ($fieldConfig['allowed'] ?? '') === '*'
                ? ($reverse ? array_keys($fieldConfig['MM_oppositeUsage'] ?? []) : [])
                : GeneralUtility::trimExplode(',', (string)($fieldConfig['allowed'] ?? ''), true),
            'select', 'inline', 'category', 'file' => [(string)($fieldConfig['foreign_table'] ?? '')],
            default => [],
        };

        $tables = [];
        foreach ($related as $relatedTable) {
            $relatedTable = (string)$relatedTable;
            if (!isset($GLOBALS['TCA'][$relatedTable])) {
                continue;
            }
            $tables[] = $relatedTable;
            foreach (array_keys($GLOBALS['TCA'][$relatedTable]['columns'] ?? []) as $relatedColumn) {
                $tables = [...$tables, ...self::relatedTables($relatedTable, (string)$relatedColumn, $depth - 1, false)];
            }
        }

        return $tables;
    }

    private function queryBuilder(string $table): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction((int)$this->context->getPropertyFromAspect('workspace', 'id', 0)));

        return $queryBuilder;
    }

    private function now(): int
    {
        return (int)$this->context->getPropertyFromAspect('date', 'timestamp');
    }
}
