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
 * same way. A b13/container element gets the content of its grid columns as
 * "regions", from the content of its page, which is read once. A menu
 * content element gets its pages or content elements as "menu", see
 * ContentMenus. Nested content is resolved a level at a time for all elements
 * of the level together. Content elements shown elsewhere, like in a form,
 * are read like the records of a shortcut, see readElements().
 *
 * @phpstan-type Entry array{row: array<string, mixed>, content: array<string, mixed>, ancestors: list<int>, shortcuts: int, containers: int, language: int|null}
 * @phpstan-type Pools array<string, array{pids: list<int>, contents: list<array{array<string, mixed>, array<string, mixed>}>}>
 *
 * @internal
 */
final readonly class PageContentReader
{
    public const RESOURCE = 'headless_content';

    /** Shortcuts nested deeper than this get no records. */
    public const MAX_SHORTCUT_DEPTH = 3;

    /** Containers nested deeper than this get empty regions. */
    public const MAX_CONTAINER_DEPTH = 10;

    private const CONTAINER_PARENT = 'tx_container_parent';

    /** Content has no endpoint of its own, so it is delivered without IRI and JSON-LD type. */
    private const LINKED_DATA_KEYS = ['@id' => true, '@type' => true];

    private const FALLBACK_KEYS = ['uid' => true, 'CType' => true, 'header' => true, ResourceSerializer::PREVIEW_STATE => true];

    public function __construct(
        private ApiRegistry $apiRegistry,
        private RecordReader $recordReader,
        private DataRepository $dataRepository,
        private PageAccess $pageAccess,
        private ContentMenus $contentMenus,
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
        $passes = $this->passes($request);
        if ($passes === []) {
            return [];
        }

        $languageId = $this->freeModeLanguageId($pageUid, $request);
        $contents = $this->readPages($passes, [$pageUid], $request, $languageId);
        $pools = [self::languageKey($languageId) => ['pids' => [$pageUid], 'contents' => $contents]];
        $entries = [];
        foreach ($contents as [$row, $content]) {
            // The content of a container is delivered in its regions only.
            if ((int)($row[self::CONTAINER_PARENT] ?? 0) <= 0) {
                $entries[] = ['row' => $row, 'content' => $content, 'ancestors' => [], 'shortcuts' => 0, 'containers' => 0, 'language' => $languageId];
            }
        }

        $contents = $this->withNestedContent($entries, $pools, $passes, $pageUid, $request, $languageId);

        return array_map(
            static fn (array $entry, array $content): array => ['colPos' => (int)$entry['row']['colPos'], 'content' => $content],
            $entries,
            $contents,
        );
    }

    /**
     * Content elements by uid, composed like the records of a shortcut on page
     * $pageUid: those a visitor may see, with their nested content. The
     * elements of $ancestors are left out, also wherever they are nested.
     *
     * @param list<int> $uids
     * @param list<int> $ancestors
     * @return list<array<string, mixed>|null> the content of each uid, null for one the visitor may not see
     */
    public function readElements(array $uids, int $pageUid, array $ancestors, ServerRequestInterface $request): array
    {
        $passes = $this->passes($request);
        if ($passes === []) {
            return array_fill(0, \count($uids), null);
        }

        $languageId = $this->freeModeLanguageId($pageUid, $request);
        $records = $this->readReferenced($passes, array_values(array_diff($uids, $ancestors)), $pageUid, $request, $languageId === null);
        $entries = [];
        $positions = [];
        foreach ($uids as $position => $uid) {
            if (!isset($records[$uid]) || self::isAncestor($records[$uid][0], $ancestors)) {
                continue;
            }
            [$row, $content] = $records[$uid];
            $entries[] = [
                'row' => $row,
                'content' => $content,
                'ancestors' => $ancestors,
                // Referenced like the records of a shortcut, an element counts as nested in one.
                'shortcuts' => 1,
                'containers' => 0,
                'language' => $languageId === null || (int)($row['sys_language_uid'] ?? 0) < 0 ? $languageId : (int)$row['sys_language_uid'],
            ];
            $positions[] = $position;
        }
        $composed = array_combine($positions, $this->withNestedContent($entries, [], $passes, $pageUid, $request, $languageId));

        return array_map(static fn (int $position): ?array => $composed[$position] ?? null, array_keys($uids));
    }

    /**
     * Each pass: definition, whether its content is projected to the fallback
     * keys, and the types it reads. None outside a site or without catalog.
     *
     * @return list<array{ApiDefinition, bool, list<string>|null}>
     */
    private function passes(ServerRequestInterface $request): array
    {
        $catalog = $this->apiRegistry->get(self::RESOURCE);
        $site = $request->getAttribute('site');
        if ($catalog === null || !$site instanceof Site) {
            return [];
        }

        $passes = [[$catalog, false, self::contentTypes($catalog, $site->getSettings())]];
        $fallbackTypes = self::fallbackTypes($catalog, $site->getSettings());
        if ($fallbackTypes !== []) {
            $passes[] = [$this->fallbackDefinition($catalog, $fallbackTypes), true, null];
        }

        return $passes;
    }

    /**
     * Adds the nested content to the entries of a nesting level: to a
     * shortcut the content elements it references, in the order of its
     * records field; to a container the content of its grid columns by
     * region, in the order of the sorting field. The level is resolved with
     * one read per pass for all references and one for the pages of the
     * containers whose content was not read yet. An element never contains
     * itself or an element it is nested in.
     *
     * @param list<Entry> $entries
     * @param Pools $pools The content read so far and the pages it is of, by language
     * @param list<array{ApiDefinition, bool, list<string>|null}> $passes
     * @param int|null $languageId The language of free mode, null when content is overlaid
     * @return list<array<string, mixed>> the contents of $entries
     */
    private function withNestedContent(array $entries, array $pools, array $passes, int $pageUid, ServerRequestInterface $request, ?int $languageId): array
    {
        // A fallback type is delivered without its columns, so without nested content too.
        $delivered = $passes[0][2] ?? [];
        $references = [];
        $containers = [];
        $unread = [];
        $menus = [];
        foreach ($entries as $index => $entry) {
            $type = (string)($entry['row']['CType'] ?? '');
            if (!\in_array($type, $delivered, true)) {
                continue;
            }
            if (ContentMenus::isMenu($type)) {
                $menus[$index] = $entry['row'];
                continue;
            }
            if ($type === 'shortcut') {
                $entries[$index]['content']['records'] = [];
                if ($entry['shortcuts'] < self::MAX_SHORTCUT_DEPTH) {
                    $references[$index] = array_values(array_diff(self::referencedUids($passes[0][0]->table, $entry['row']), [...$entry['ancestors'], (int)$entry['row']['uid']]));
                }
                continue;
            }
            $regions = RegionMapper::containerRegionsOf($type);
            if ($regions === null) {
                continue;
            }
            $entries[$index]['content']['regions'] = array_fill_keys(array_unique($regions), []);
            if ($entry['containers'] < self::MAX_CONTAINER_DEPTH) {
                $containers[$index] = $regions;
                $key = self::languageKey($entry['language']);
                $pid = (int)$entry['row']['pid'];
                if (!\in_array($pid, $pools[$key]['pids'] ?? [], true)) {
                    $unread[$key]['language'] = $entry['language'];
                    $unread[$key]['pids'][$pid] = $pid;
                }
            }
        }

        $menuContents = $this->contentMenus->read($menus, $pageUid, $languageId, $request);
        foreach (array_keys($entries) as $index) {
            if (isset($menuContents[$index])) {
                $entries[$index]['content']['menu'] = $menuContents[$index];
            }
        }

        // Children are stored on the page of their container, so the content of the page holds them.
        foreach ($unread as $key => ['language' => $language, 'pids' => $pids]) {
            $pools[$key] = [
                'pids' => [...$pools[$key]['pids'] ?? [], ...array_values($pids)],
                'contents' => [...$pools[$key]['contents'] ?? [], ...$this->readPages($passes, array_values($pids), $request, $language)],
            ];
        }

        $nested = [];
        $parents = [];
        $uids = array_values(array_unique(array_merge(...array_values($references))));
        if ($uids !== []) {
            // References point at records of the default language, unless free mode shows records as they are.
            $records = $this->readReferenced($passes, $uids, $pageUid, $request, $languageId === null);
            foreach ($references as $index => $referencedUids) {
                foreach ($referencedUids as $uid) {
                    if (!isset($records[$uid]) || self::isAncestor($records[$uid][0], [...$entries[$index]['ancestors'], (int)$entries[$index]['row']['uid']])) {
                        continue;
                    }
                    [$row, $content] = $records[$uid];
                    $nested[] = [
                        'row' => $row,
                        'content' => $content,
                        'ancestors' => [...$entries[$index]['ancestors'], (int)$entries[$index]['row']['uid']],
                        'shortcuts' => $entries[$index]['shortcuts'] + 1,
                        'containers' => $entries[$index]['containers'],
                        // In free mode a container's children are of its own language.
                        'language' => $languageId === null || (int)($row['sys_language_uid'] ?? 0) < 0 ? $languageId : (int)$row['sys_language_uid'],
                    ];
                    $parents[] = [$index, null];
                }
            }
        }
        foreach ($containers as $index => $regions) {
            $entry = $entries[$index];
            // Children point at the default-language container, in free mode also at its translation.
            $identities = array_filter([(int)$entry['row']['uid'], (int)($entry['row']['_LOCALIZED_UID'] ?? 0), (int)($entry['row']['l18n_parent'] ?? 0)]);
            $ancestors = [...$entry['ancestors'], (int)$entry['row']['uid']];
            foreach ($pools[self::languageKey($entry['language'])]['contents'] ?? [] as [$row, $content]) {
                $region = $regions[(int)($row['colPos'] ?? 0)] ?? null;
                if ($region === null || !\in_array((int)($row[self::CONTAINER_PARENT] ?? 0), $identities, true) || self::isAncestor($row, $ancestors)) {
                    continue;
                }
                $nested[] = [
                    'row' => $row,
                    'content' => $content,
                    'ancestors' => $ancestors,
                    'shortcuts' => $entry['shortcuts'],
                    'containers' => $entry['containers'] + 1,
                    'language' => $entry['language'],
                ];
                $parents[] = [$index, $region];
            }
        }

        if ($nested !== []) {
            foreach ($this->withNestedContent($nested, $pools, $passes, $pageUid, $request, $languageId) as $position => $content) {
                [$index, $region] = $parents[$position];
                if ($region === null) {
                    $entries[$index]['content']['records'][] = $content;
                } else {
                    $entries[$index]['content']['regions'][$region][] = $content;
                }
            }
        }

        return array_map(static function (array $entry): array {
            if (isset($entry['content']['regions'])) {
                $entry['content']['regions'] = (object)$entry['content']['regions'];
            }

            return $entry['content'];
        }, $entries);
    }

    /**
     * The content of some pages in a language, in the order of the sorting field.
     *
     * @param list<array{ApiDefinition, bool, list<string>|null}> $passes
     * @param list<int> $pids
     * @param int|null $languageId The language of free mode, null to overlay default-language content
     * @return list<array{array<string, mixed>, array<string, mixed>}> raw row and content
     */
    private function readPages(array $passes, array $pids, ServerRequestInterface $request, ?int $languageId): array
    {
        $contents = [];
        foreach ($passes as [$definition, $isFallback, $types]) {
            foreach ($this->recordReader->readByPid($definition, $pids, $request, $languageId, $types) as [$row, $content]) {
                $contents[] = [$row, self::project($content, $isFallback)];
            }
        }
        usort($contents, static fn (array $a, array $b): int => [(int)$a[0]['sorting'], (int)$a[0]['uid']] <=> [(int)$b[0]['sorting'], (int)$b[0]['uid']]);

        return $contents;
    }

    private static function languageKey(?int $languageId): string
    {
        return $languageId === null ? 'overlay' : (string)$languageId;
    }

    /**
     * Whether a read row is one of the elements it would be nested in, or a
     * translation of one: free mode reads translations as they are.
     *
     * @param array<string, mixed> $row
     * @param list<int> $ancestors
     */
    private static function isAncestor(array $row, array $ancestors): bool
    {
        return array_intersect([(int)$row['uid'], (int)($row['l18n_parent'] ?? 0)], $ancestors) !== [];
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
