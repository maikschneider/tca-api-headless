<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\DataAccess\DataRepository;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApi\Serializer\ResourceSerializer;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Reads the content elements of a page through TCA API's read pipeline, in two
 * passes: the content types of headless_content a site delivers
 * (tca_api_headless.contentTypes) with their columns, and the fallback types
 * it allows (tca_api_headless.fallbackCTypes) as {uid, CType, header}. Other
 * content types are left out.
 *
 * A shortcut gets the content elements it references as "records", read the
 * same way, a level of nested shortcuts at a time.
 *
 * @internal
 */
final readonly class PageContentReader
{
    public const RESOURCE = 'headless_content';

    /** Shortcuts nested deeper than this get no records. */
    public const MAX_SHORTCUT_DEPTH = 3;

    /** Content has no endpoint of its own, so it is delivered without IRI and JSON-LD type. */
    private const LINKED_DATA_KEYS = ['@id' => true, '@type' => true];

    private const FALLBACK_KEYS = ['uid' => true, 'CType' => true, 'header' => true, ResourceSerializer::PREVIEW_STATE => true];

    public function __construct(
        private ApiRegistry $apiRegistry,
        private RecordReader $recordReader,
        private DataRepository $dataRepository,
        private PageAccess $pageAccess,
    ) {
    }

    /**
     * The content types of $catalog a site delivers with their columns.
     *
     * @return list<string>
     * @throws \UnexpectedValueException for a type outside the catalog
     */
    public static function contentTypes(ApiDefinition $catalog, SiteSettings $settings): array
    {
        $types = array_values(array_unique(array_map(strval(...), (array)$settings->get('tca_api_headless.contentTypes', []))));
        $unknown = array_diff($types, $catalog->recordTypes ?? []);
        if ($unknown !== []) {
            throw new \UnexpectedValueException(sprintf(
                'tca_api_headless.contentTypes lists "%s", which the %s catalog does not describe. Add the type to its recordTypes or list it in tca_api_headless.fallbackCTypes.',
                implode('", "', $unknown),
                $catalog->resourceName,
            ), 1796841600);
        }

        return $types;
    }

    /**
     * The fallback types a site allows beyond the content types it delivers with their columns.
     *
     * @return list<string>
     */
    public static function fallbackTypes(ApiDefinition $catalog, SiteSettings $settings): array
    {
        return array_values(array_diff(
            array_map(strval(...), (array)$settings->get('tca_api_headless.fallbackCTypes', [])),
            self::contentTypes($catalog, $settings),
        ));
    }

    /**
     * @return list<array{colPos: int, content: array<string, mixed>}> in the order of the sorting field
     */
    public function read(int $pageUid, ServerRequestInterface $request): array
    {
        $catalog = $this->apiRegistry->get(self::RESOURCE);
        $site = $request->getAttribute('site');
        if ($catalog === null || !$site instanceof Site) {
            return [];
        }

        // Each pass: definition, whether its content is projected to the fallback keys, and the types it reads.
        $passes = [[$catalog, false, self::contentTypes($catalog, $site->getSettings())]];
        $fallbackTypes = self::fallbackTypes($catalog, $site->getSettings());
        if ($fallbackTypes !== []) {
            $passes[] = [$this->fallbackDefinition($catalog, $fallbackTypes), true, null];
        }

        $languageId = $this->freeModeLanguageId($pageUid, $request);
        $entries = [];
        foreach ($passes as [$definition, $isFallback, $types]) {
            foreach ($this->recordReader->readByPid($definition, [$pageUid], $request, $languageId, $types) as [$row, $content]) {
                $entries[] = [$row, self::project($content, $isFallback), []];
            }
        }
        usort($entries, static fn (array $a, array $b): int => [(int)$a[0]['sorting'], (int)$a[0]['uid']] <=> [(int)$b[0]['sorting'], (int)$b[0]['uid']]);

        // References point at records of the default language, unless free mode shows records as they are.
        $contents = $this->withShortcutRecords($entries, 1, $passes, $pageUid, $request, $languageId === null);

        return array_map(
            static fn (array $entry, array $content): array => ['colPos' => (int)$entry[0]['colPos'], 'content' => $content],
            $entries,
            $contents,
        );
    }

    /**
     * Adds the referenced content elements to the shortcuts among $entries,
     * in the order of their records field. All shortcuts of a nesting level
     * are resolved together. A shortcut never contains itself or a shortcut
     * it is nested in.
     *
     * @param list<array{array<string, mixed>, array<string, mixed>, list<int>}> $entries raw row, content
     *        and the uids of the shortcuts it is nested in
     * @param list<array{ApiDefinition, bool, list<string>|null}> $passes
     * @param bool $overlay Whether references point at default-language records to overlay
     * @return list<array<string, mixed>> the contents of $entries
     */
    private function withShortcutRecords(array $entries, int $depth, array $passes, int $pageUid, ServerRequestInterface $request, bool $overlay): array
    {
        $references = [];
        // A shortcut of a fallback type is delivered without its columns, so without its records too.
        $delivered = \in_array('shortcut', $passes[0][2] ?? [], true);
        foreach ($entries as $index => [$row, , $ancestors]) {
            if (!$delivered || ($row['CType'] ?? null) !== 'shortcut') {
                continue;
            }
            $entries[$index][1]['records'] = [];
            if ($depth <= self::MAX_SHORTCUT_DEPTH) {
                $references[$index] = array_values(array_diff(self::referencedUids($passes[0][0]->table, $row), [...$ancestors, (int)$row['uid']]));
            }
        }

        $uids = array_values(array_unique(array_merge(...array_values($references))));
        if ($uids !== []) {
            $records = $this->readReferenced($passes, $uids, $pageUid, $request, $overlay);
            $nested = [];
            $shortcuts = [];
            foreach ($references as $index => $referencedUids) {
                foreach ($referencedUids as $uid) {
                    if (isset($records[$uid])) {
                        $nested[] = [...$records[$uid], [...$entries[$index][2], (int)$entries[$index][0]['uid']]];
                        $shortcuts[] = $index;
                    }
                }
            }
            foreach ($this->withShortcutRecords($nested, $depth + 1, $passes, $pageUid, $request, $overlay) as $position => $content) {
                $entries[$shortcuts[$position]][1]['records'][] = $content;
            }
        }

        return array_column($entries, 1);
    }

    /**
     * The referenced content elements a visitor may see, like the frontend's
     * RECORDS object: visible, in the request language, granted to the user's
     * groups and stored on a page the visitor may access, also through the
     * restrictions its ancestors extend to subpages.
     *
     * @param list<array{ApiDefinition, bool, list<string>|null}> $passes
     * @param list<int> $uids
     * @return array<int, array{array<string, mixed>, array<string, mixed>}> raw row and content by uid
     */
    private function readReferenced(array $passes, array $uids, int $pageUid, ServerRequestInterface $request, bool $overlay): array
    {
        $records = [];
        foreach ($passes as [$definition, $isFallback, $types]) {
            foreach ($this->recordReader->readByUid($definition, $uids, $request, $overlay, $types) as [$row, $content]) {
                $records[(int)$row['uid']] = [$row, self::project($content, $isFallback)];
            }
        }

        $pids = array_values(array_diff(array_unique(array_map(static fn (array $record): int => (int)$record[0]['pid'], $records)), [$pageUid]));
        $language = $request->getAttribute('tca_api.language');
        $accessiblePids = [$pageUid, ...$this->pageAccess->filter($pids, $language instanceof SiteLanguage ? $language->getLanguageId() : 0)];

        return array_filter($records, static fn (array $record): bool => \in_array((int)$record[0]['pid'], $accessiblePids, true));
    }

    /**
     * @param array<string, mixed> $row
     * @return list<int>
     */
    private static function referencedUids(string $table, array $row): array
    {
        $uids = [];
        foreach (GeneralUtility::trimExplode(',', (string)($row['records'] ?? ''), true) as $reference) {
            // The group field stores "<table>_<uid>" when it allows more than one table.
            if (preg_match('/^(?:' . preg_quote($table, '/') . '_)?([1-9]\d*)$/', $reference, $matches) === 1) {
                $uids[] = (int)$matches[1];
            }
        }

        return $uids;
    }

    /**
     * @param array<string, mixed> $content
     * @return array<string, mixed>
     */
    private static function project(array $content, bool $isFallback): array
    {
        return $isFallback ? array_intersect_key($content, self::FALLBACK_KEYS) : array_diff_key($content, self::LINKED_DATA_KEYS);
    }

    /**
     * In free mode (fallbackType "free") content is not translated record by
     * record: a page shows the content of its own language. A page without a
     * translation is served in the default language, and so is its content.
     * Null in the other modes, which overlay default-language content.
     */
    private function freeModeLanguageId(int $pageUid, ServerRequestInterface $request): ?int
    {
        $language = $request->getAttribute('tca_api.language');
        if (!$language instanceof SiteLanguage || $language->getLanguageId() === 0 || $language->getFallbackType() !== 'free') {
            return null;
        }
        $page = $this->dataRepository->findByIdsWithOverlay('pages', [$pageUid], $language)[$pageUid] ?? [];

        return isset($page['_LOCALIZED_UID']) ? $language->getLanguageId() : 0;
    }

    /**
     * @param list<string> $types
     */
    private function fallbackDefinition(ApiDefinition $catalog, array $types): ApiDefinition
    {
        return ApiDefinition::fromArray([
            'general' => [
                'table' => $catalog->table,
                'resourceName' => $catalog->resourceName,
                'resourceType' => $catalog->resourceType . 'Fallback',
                'operations' => [],
                'recordTypes' => $types,
                'enabledSetting' => $catalog->enabledSetting,
            ],
            'columns' => [
                'CType' => ['groups' => ['show']],
                'header' => ['groups' => ['show']],
            ],
            'cache' => ['enabled' => false],
        ]);
    }
}
