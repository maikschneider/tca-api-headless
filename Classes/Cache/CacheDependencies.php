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
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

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
