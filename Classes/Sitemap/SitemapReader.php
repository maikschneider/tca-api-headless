<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Sitemap;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Dispatcher\RequestContext;
use MaikSchneider\TcaApi\Enum\AccessRole;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApiHeadless\Composition\PageAccess;
use MaikSchneider\TcaApiHeadless\Composition\RecordReader;
use MaikSchneider\TcaApiHeadless\Navigation\PageTree;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessPageHandler;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryHelper;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Schema\Capability\SystemInternalFieldCapability;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The URLs of the sitemaps of a site in the request language: the pages, like
 * EXT:seo's pages sitemap with its site settings seo.sitemap.pages.*, and the
 * records of the registered record sitemaps, like EXT:seo's records sitemap.
 * Only pages and records the visitor may see are listed, on the frontend base.
 *
 * @phpstan-type Url array{loc: string, lastModified: int, changefreq: string|null, priority: float}
 *
 * @internal
 */
final readonly class SitemapReader
{
    public const PAGES = 'pages';

    // The defaults of EXT:seo's sitemap site set, for sites without it.
    private const EXCLUDED_DOKTYPES = '3, 4, 6, 7, 199, 254';

    private const ADDITIONAL_WHERE = "{#no_index} = 0 AND {#canonical_link} = ''";

    private const RECORD_PRIORITY = 0.5;

    /**
     * @param iterable<RecordSitemap> $recordSitemaps
     */
    public function __construct(
        #[AutowireIterator(RecordSitemap::TAG)]
        private iterable $recordSitemaps,
        private ApiRegistry $apiRegistry,
        private RecordReader $recordReader,
        private PageAccess $pageAccess,
        private PageTree $pageTree,
        private PageRepository $pageRepository,
        private FrontendBase $frontendBase,
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $schemaFactory,
        private Context $context,
    ) {
    }

    /**
     * The names of the sitemaps of a site: the pages and the record sitemaps
     * of the resources the site serves.
     *
     * @return list<string>
     * @throws \InvalidArgumentException when a record sitemap is misconfigured
     */
    public function keys(RequestContext $context): array
    {
        return array_map(strval(...), array_keys($this->sitemaps($context)));
    }

    /**
     * The URLs of a sitemap of the request site, in the request language, or
     * null when the site has no such sitemap.
     *
     * @return list<Url>|null
     */
    public function urls(string $key, ApiDefinition $config, ServerRequestInterface $request): ?array
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            return null;
        }
        $sitemaps = $this->sitemaps(new RequestContext($site->getSettings(), $request));
        if (!\array_key_exists($key, $sitemaps)) {
            return null;
        }

        $recordSitemap = $sitemaps[$key];

        return $recordSitemap === null
            ? array_column($this->pageRecords($config, $request, $site, $language), 1)
            : $this->records($recordSitemap[0], $recordSitemap[1], $request, $language);
    }

    /**
     * @return array<string, array{RecordSitemap, ApiDefinition}|null>
     */
    private function sitemaps(RequestContext $context): array
    {
        $sitemaps = [self::PAGES => null];
        $keys = [self::PAGES => true];
        foreach ($this->recordSitemaps as $sitemap) {
            $key = $sitemap->key();
            if (preg_match('/^[A-Za-z0-9_-]+\z/', $key) !== 1 || isset($keys[$key])) {
                throw new \InvalidArgumentException(\sprintf('The record sitemap "%s" of %s needs a unique name of letters, digits, "-" and "_".', $key, $sitemap::class), 1797200001);
            }
            $keys[$key] = true;
            $resource = $this->apiRegistry->get($sitemap->resource());
            if ($resource === null) {
                throw new \InvalidArgumentException(\sprintf('The record sitemap "%s" lists the records of the resource "%s", which does not exist.', $key, $sitemap->resource()), 1797200002);
            }
            // Only records anyone may list: a sitemap is public, and its cache is shared.
            if ($context->isDefinitionEnabled($resource) && $context->isResourceAllowed($resource->resourceName) && $resource->readRole('list') === AccessRole::PUBLIC) {
                $sitemaps[$key] = [$sitemap, $resource];
            }
        }

        return $sitemaps;
    }

    /**
     * The pages of the pages sitemap: the pages of the site that the frontend
     * serves in the language, by uid, each as the record in the language and
     * its URL.
     *
     * @return list<array{array<string, mixed>, Url}>
     */
    public function pageRecords(ApiDefinition $config, ServerRequestInterface $request, Site $site, SiteLanguage $language): array
    {
        $pages = [];
        foreach ($this->recordReader->readByUid($config, $this->candidates($site, $language), $request, true) as [$page]) {
            if (!$this->pageTree->isInMenu($page, $language, true)) {
                continue;
            }
            $changefreq = (string)($page['sitemap_changefreq'] ?? '');
            $pages[(int)$page['uid']] = [$page, [
                'loc' => $this->frontendBase->pageUrl($page, $site, $language, $request),
                'lastModified' => (int)(($page['SYS_LASTCHANGED'] ?? 0) ?: ($page['tstamp'] ?? 0)),
                'changefreq' => $changefreq !== '' ? $changefreq : null,
                'priority' => (float)($page['sitemap_priority'] ?? 0),
            ]];
        }
        ksort($pages);

        return array_values($pages);
    }

    /**
     * The pages EXT:seo's pages sitemap selects, of the types headless_pages
     * delivers, that are visible through their ancestors.
     *
     * @return list<int>
     */
    private function candidates(Site $site, SiteLanguage $language): array
    {
        $settings = $site->getSettings();
        $rootUid = $site->getRootPageId();
        $excluded = GeneralUtility::intExplode(',', (string)$settings->get('seo.sitemap.pages.excludePagesRecursive', ''), true);
        // Every page, visible or not: PageAccess decides, and lets a cached sitemap expire when one starts or ends.
        $uids = [$rootUid, ...$this->pageRepository->getDescendantPageIdsRecursive($rootUid, 99, 0, [...$excluded, ...array_keys($this->pageTree->otherSiteRoots($site))], true)];

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction((int)$this->context->getPropertyFromAspect('workspace', 'id', 0)));
        $constraints = [$queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY))];
        $additionalWhere = trim((string)$settings->get('seo.sitemap.pages.additionalWhere', self::ADDITIONAL_WHERE));
        if ($additionalWhere !== '') {
            $constraints[] = QueryHelper::quoteDatabaseIdentifiers($queryBuilder->getConnection(), QueryHelper::stripLogicalOperatorPrefix($additionalWhere));
        }
        $excludedTypes = GeneralUtility::intExplode(',', (string)$settings->get('seo.sitemap.pages.excludedDoktypes', self::EXCLUDED_DOKTYPES), true);
        if ($excludedTypes !== []) {
            $constraints[] = $queryBuilder->expr()->notIn('doktype', $queryBuilder->createNamedParameter($excludedTypes, Connection::PARAM_INT_ARRAY));
        }
        $deliveredTypes = $this->apiRegistry->get(HeadlessPageHandler::LOOKUP_RESOURCE)?->recordTypes;
        if ($deliveredTypes !== null) {
            $constraints[] = $queryBuilder->expr()->in('doktype', $queryBuilder->createNamedParameter(array_map(intval(...), $deliveredTypes), Connection::PARAM_INT_ARRAY));
        }

        $candidates = array_map(intval(...), $queryBuilder->select('uid')->from('pages')->where(...$constraints)->executeQuery()->fetchFirstColumn());
        // In another language, the translation of a page must meet the condition as well, e.g. not be no_index itself.
        if ($additionalWhere !== '' && $language->getLanguageId() > 0 && $candidates !== []) {
            $candidates = array_values(array_diff($candidates, $this->translationsNotMeeting($additionalWhere, $candidates, $language->getLanguageId())));
        }

        return $this->pageAccess->filter($candidates, $language->getLanguageId());
    }

    /**
     * @param non-empty-list<int> $pageUids
     * @return list<int> those of $pageUids whose translation in the language doesn't meet the condition
     */
    private function translationsNotMeeting(string $condition, array $pageUids, int $languageId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('pages');
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction((int)$this->context->getPropertyFromAspect('workspace', 'id', 0)));

        // A condition that is NULL is not met either.
        $rows = $queryBuilder
            ->select('l10n_parent')
            ->addSelectLiteral('CASE WHEN ' . QueryHelper::quoteDatabaseIdentifiers($queryBuilder->getConnection(), QueryHelper::stripLogicalOperatorPrefix($condition)) . ' THEN 1 ELSE 0 END AS ' . $queryBuilder->quoteIdentifier('meets'))
            ->from('pages')
            ->where(
                $queryBuilder->expr()->in('l10n_parent', $queryBuilder->createNamedParameter($pageUids, Connection::PARAM_INT_ARRAY)),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)),
            )
            ->executeQuery()
            ->fetchAllAssociative();

        return array_values(array_map(
            static fn (array $row): int => (int)$row['l10n_parent'],
            array_filter($rows, static fn (array $row): bool => (int)$row['meets'] !== 1),
        ));
    }

    /**
     * The records of a record sitemap in the language, by uid.
     *
     * @return list<Url>
     */
    private function records(RecordSitemap $sitemap, ApiDefinition $resource, ServerRequestInterface $request, SiteLanguage $language): array
    {
        $schema = $this->schemaFactory->get($resource->table);
        $updatedAt = $schema->hasCapability(TcaSchemaCapability::UpdatedAt) ? $schema->getCapability(TcaSchemaCapability::UpdatedAt) : null;
        $updatedAtField = $updatedAt instanceof SystemInternalFieldCapability ? $updatedAt->getFieldName() : null;

        $urls = [];
        foreach ($this->recordReader->readInLanguage($resource, $request, $language->getLanguageId()) as [$row, $record]) {
            $url = $record[$sitemap->urlProperty()] ?? null;
            if (!\is_string($url) || $url === '') {
                continue;
            }
            $urls[] = [
                'loc' => $url,
                'lastModified' => $updatedAtField !== null ? (int)($row[$updatedAtField] ?? 0) : 0,
                'changefreq' => null,
                'priority' => self::RECORD_PRIORITY,
            ];
        }

        return $urls;
    }
}
