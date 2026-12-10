<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\DataAccess\DataRepository;
use MaikSchneider\TcaApi\DataAccess\EmbedPreloader;
use MaikSchneider\TcaApi\Filter\ExactFilter;
use MaikSchneider\TcaApi\Filter\FilterContext;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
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
        private ApiRegistry $apiRegistry,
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
        foreach (array_keys($this->embeddedTables($config, $allowedResources)) as $table) {
            $this->cacheDependencies->expireWithTable($table);
        }
        $preloaded = $this->embedPreloader->preload($rows, $config, $language, [], 'show', $allowedResources) + ['__request' => $request];
        $apiPrefix = (string)$request->getAttribute('tca_api.api_prefix', '/_api');
        $serialized = $this->serializer->serializeCollection($rows, $config, $apiPrefix . '/' . $config->resourceName, [], $preloaded, 'show');

        return array_map(null, $rows, $serialized);
    }

    /**
     * The tables records of $config embed, also within embedded records down to
     * the embed depth. Embedded records are read without their start and end
     * times, so a response expires with the next start or end of any record of
     * these tables.
     *
     * @param list<string> $allowedResources
     * @param int|null $depth the embed depth left, null for the columns' own
     * @return array<string, true>
     */
    private function embeddedTables(ApiDefinition $config, array $allowedResources, ?int $depth = null): array
    {
        $tables = [];
        foreach ($config->columns as $name => $column) {
            $columnDepth = $depth ?? $column->embedDepth();
            if (!$column->embed || $columnDepth < 1) {
                continue;
            }
            $fieldConfig = $GLOBALS['TCA'][$config->table]['columns'][$column->column ?? $name]['config'] ?? [];
            $related = ($fieldConfig['type'] ?? '') === 'group'
                ? GeneralUtility::trimExplode(',', (string)($fieldConfig['allowed'] ?? ''), true)
                : [(string)($fieldConfig['foreign_table'] ?? '')];
            foreach ($related as $table) {
                if (!isset($GLOBALS['TCA'][$table])) {
                    continue;
                }
                $tables[$table] = true;
                $relatedConfig = $this->apiRegistry->getRelated($table, $config, $column->resourceName, $allowedResources);
                if ($relatedConfig !== null && $columnDepth > 1) {
                    $tables += $this->embeddedTables($relatedConfig, $allowedResources, $columnDepth - 1);
                }
            }
        }

        return $tables;
    }
}
