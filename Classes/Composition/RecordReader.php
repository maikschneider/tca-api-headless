<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\DataAccess\DataRepository;
use MaikSchneider\TcaApi\DataAccess\EmbedPreloader;
use MaikSchneider\TcaApi\Filter\ExactFilter;
use MaikSchneider\TcaApi\Filter\FilterContext;
use MaikSchneider\TcaApi\Serializer\ResourceSerializer;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Schema\Capability\TcaSchemaCapability;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Reads records through TCA API's read pipeline in a single query: language
 * overlay (or the records as they are), enable fields, the frontend user
 * groups of the request, embeds and column processors of the definition.
 *
 * @internal
 */
final readonly class RecordReader
{
    public function __construct(
        private DataRepository $dataRepository,
        private EmbedPreloader $embedPreloader,
        private ResourceSerializer $serializer,
        private FrontendGroups $frontendGroups,
        private TcaSchemaFactory $schemaFactory,
        private CacheDependencies $cacheDependencies,
    ) {
    }

    /**
     * The records stored on some pages.
     *
     * @param list<int> $pids
     * @param int|null $languageId Read the records of this language (and of all languages) as they
     *                             are, instead of the default-language records with their overlay
     * @param list<string>|null $recordTypes Only records of these of the definition's record types
     * @return list<array{array<string, mixed>, array<string, mixed>}> raw row and serialized record, by sorting
     */
    public function readByPid(ApiDefinition $config, array $pids, ServerRequestInterface $request, ?int $languageId = null, ?array $recordTypes = null): array
    {
        $constraints = [[ExactFilter::class, new FilterContext($pids, $config->table, 't.pid', ['type' => 'int'], $request, $config)]];
        $overlay = true;
        $schema = $this->schemaFactory->get($config->table);
        if ($languageId !== null && $schema->isLanguageAware()) {
            $languageField = $schema->getCapability(TcaSchemaCapability::Language)->getLanguageField()->getName();
            $constraints[] = [ExactFilter::class, new FilterContext([$languageId, -1], $config->table, 't.' . $languageField, ['type' => 'int'], $request, $config)];
            $overlay = false;
        }

        // DataHandler flushes the pageId tag of the page a record is created on, moved to or changed on.
        foreach ($pids as $pid) {
            $this->cacheDependencies->addTag('pageId_' . $pid);
        }

        return $this->read($config, $constraints, $request, $overlay, $recordTypes);
    }

    /**
     * Records by uid: default-language records with their overlay, or with
     * $overlay false the records as they are, whatever their language.
     *
     * @param list<int> $uids
     * @param list<string>|null $recordTypes Only records of these of the definition's record types
     * @return list<array{array<string, mixed>, array<string, mixed>}> raw row and serialized record
     */
    public function readByUid(ApiDefinition $config, array $uids, ServerRequestInterface $request, bool $overlay, ?array $recordTypes = null): array
    {
        if ($uids === []) {
            return [];
        }
        $constraints = [[ExactFilter::class, new FilterContext($uids, $config->table, 't.uid', ['type' => 'int'], $request, $config)]];
        // Records left out (hidden, untranslated, on another page) only reappear by an edit of the table.
        $this->cacheDependencies->addTag($config->table);

        return $this->read($config, $constraints, $request, $overlay, $recordTypes);
    }

    /**
     * @param list<array{class-string, FilterContext}> $constraints
     * @param list<string>|null $recordTypes
     * @return list<array{array<string, mixed>, array<string, mixed>}>
     */
    private function read(ApiDefinition $config, array $constraints, ServerRequestInterface $request, bool $overlay, ?array $recordTypes): array
    {
        $language = $request->getAttribute('tca_api.language');
        $constraints[] = [FrontendGroupFilter::class, new FilterContext(null, $config->table, 't.fe_group', [], $request, $config)];
        $overlayLanguage = $overlay ? $language : null;

        $this->cacheDependencies->expireWithRecords($config->table, $constraints, $config, $overlayLanguage);
        $rows = $this->dataRepository->findCollection($config->table, $constraints, 0, 0, ['sorting' => 'asc'], $config, $overlayLanguage);
        // The query checks the groups of the default language; a translation may restrict itself further.
        $rows = array_values(array_filter($rows, fn (array $row): bool => $this->frontendGroups->grant($row['fe_group'] ?? '')));
        // Filtered after the query, which a preview overlays with workspace versions that may change the type.
        if ($recordTypes !== null && $config->recordTypeField !== null) {
            $rows = array_values(array_filter($rows, static fn (array $row): bool => \in_array((string)($row[$config->recordTypeField] ?? ''), $recordTypes, true)));
        }
        if ($rows === []) {
            return [];
        }

        $allowedResources = $request->getAttribute('tca_api.allowed_resources');
        $allowedResources = \is_array($allowedResources) ? array_values(array_filter($allowedResources, \is_string(...))) : [];
        // Embedded records are read without their start and end times.
        $embeddedTables = [];
        foreach ($config->columns as $name => $column) {
            $embeddedTables = [...$embeddedTables, ...self::relatedTables($config->table, $column->column ?? $name, $column->embedDepth())];
        }
        foreach (array_unique($embeddedTables) as $table) {
            $this->cacheDependencies->expireWithTable($table);
        }
        $preloaded = $this->embedPreloader->preload($rows, $config, $language, [], 'show', $allowedResources) + ['__request' => $request];
        $apiPrefix = (string)$request->getAttribute('tca_api.api_prefix', '/_api');
        $serialized = $this->serializer->serializeCollection($rows, $config, $apiPrefix . '/' . $config->resourceName, [], $preloaded, 'show');

        return array_map(null, $rows, $serialized);
    }

    /**
     * The tables a relation column may embed records of, and down to $depth
     * levels the tables of any relation of these: more than TCA API embeds,
     * never less.
     *
     * @return list<string>
     */
    private static function relatedTables(string $table, string $column, int $depth): array
    {
        if ($depth < 1) {
            return [];
        }

        $fieldConfig = $GLOBALS['TCA'][$table]['columns'][$column]['config'] ?? [];
        $related = match ($fieldConfig['type'] ?? '') {
            'group' => ($fieldConfig['allowed'] ?? '') === '*'
                ? array_keys($fieldConfig['MM_oppositeUsage'] ?? [])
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
                $tables = [...$tables, ...self::relatedTables($relatedTable, (string)$relatedColumn, $depth - 1)];
            }
        }

        return $tables;
    }
}
