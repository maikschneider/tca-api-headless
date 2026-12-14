<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApi\DataAccess\PreloadedFileReferences;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The files of file links elements (`uploads`) in the order the frontend lists
 * them: the referenced files followed by those of the file collections, each
 * file once, by `filelink_sorting` and `filelink_sorting_direction` like
 * fluid_styled_content's files processor, else as listed.
 *
 * @internal
 */
final readonly class FileLinks
{
    private const TABLE = 'tt_content';
    private const COLUMN = 'media';

    public function __construct(
        private FileRepository $fileRepository,
        private FileCollections $fileCollections,
        private CacheDependencies $cacheDependencies,
    ) {
    }

    /**
     * The preloaded file references of $rows with those of their file links
     * elements completed by their collections and sorted, read here only for
     * elements the preload doesn't cover, so the serializer reads them no
     * second time.
     *
     * @param list<array<string, mixed>> $rows
     */
    public function preload(string $table, array $rows, ?PreloadedFileReferences $preloaded): ?PreloadedFileReferences
    {
        if ($table !== self::TABLE) {
            return $preloaded;
        }

        $rows = array_values(array_filter($rows, static fn (array $row): bool => ($row['CType'] ?? '') === 'uploads'));
        $collectionUids = array_map(self::collectionUids(...), $rows);
        $collections = $this->fileCollections->files(array_values(array_unique(array_merge(...$collectionUids))));

        $sorted = [];
        foreach ($rows as $index => $row) {
            // A translation owns its file references, stored against its own uid.
            $owner = (int)($row['_LOCALIZED_UID'] ?? $row['uid']);
            $references = array_values($preloaded?->find(self::COLUMN, $owner) ?? $this->fileRepository->findByRelation(self::TABLE, self::COLUMN, $owner));
            foreach ($collectionUids[$index] as $uid) {
                $references = [...$references, ...$collections[$uid] ?? []];
            }
            $references = self::unique($references);
            $this->dependOnFiles($references);
            $sorted[$owner] = self::sort($references, (string)($row['filelink_sorting'] ?? ''), (string)($row['filelink_sorting_direction'] ?? ''));
        }
        if ($sorted === []) {
            return $preloaded;
        }

        $sortedPreload = new PreloadedFileReferences([], [self::COLUMN => $sorted]);

        return $preloaded === null ? $sortedPreload : $sortedPreload->merge($preloaded);
    }

    /**
     * @param array<string, mixed> $row
     * @return list<int>
     */
    private static function collectionUids(array $row): array
    {
        return array_values(array_unique(array_filter(GeneralUtility::intExplode(',', (string)($row['file_collections'] ?? ''), true), static fn (int $uid): bool => $uid > 0)));
    }

    /**
     * The references without later ones to a file listed before.
     *
     * @param list<FileReference> $references
     * @return list<FileReference>
     */
    private static function unique(array $references): array
    {
        $unique = [];
        foreach ($references as $reference) {
            $unique[$reference->getOriginalFile()->getUid()] ??= $reference;
        }

        return array_values($unique);
    }

    /**
     * Mirrors FileCollector::sort(): a natural, case-insensitive comparison of
     * the property, descending for `desc`, ascending otherwise.
     *
     * @param list<FileReference> $references
     * @return list<FileReference>
     */
    private static function sort(array $references, string $property, string $direction): array
    {
        if ($property === '' || \count($references) < 2) {
            return $references;
        }

        $multiplier = \in_array(strtolower($direction), ['descending', 'desc'], true) ? -1 : 1;
        usort($references, static function (FileReference $a, FileReference $b) use ($property, $multiplier): int {
            if (!$a->hasProperty($property) || !$b->hasProperty($property)) {
                return 0;
            }

            return strnatcasecmp((string)$a->getProperty($property), (string)$b->getProperty($property)) * $multiplier;
        });

        return $references;
    }

    /**
     * Names, sizes, titles and descriptions of the files, which also decide their
     * order, change with the file (flushed by TYPO3 14 with `frontend.cache.autoTagging`)
     * and its metadata (flushed by DataHandler, the translation's on its own).
     *
     * @param list<FileReference> $references
     */
    private function dependOnFiles(array $references): void
    {
        foreach ($references as $reference) {
            $file = $reference->getOriginalFile();
            $this->cacheDependencies->addTag('sys_file_' . $file->getUid());
            $metaData = $file->getMetaData()->get();
            foreach (['uid', '_LOCALIZED_UID'] as $key) {
                if ((int)($metaData[$key] ?? 0) > 0) {
                    $this->cacheDependencies->addTag('sys_file_metadata_' . (int)$metaData[$key]);
                }
            }
        }
    }
}
