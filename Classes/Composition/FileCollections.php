<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApi\DataAccess\DataRepository;
use MaikSchneider\TcaApi\DataAccess\PreviewOverlay;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Collection\AbstractFileCollection;
use TYPO3\CMS\Core\Resource\Collection\CategoryBasedFileCollection;
use TYPO3\CMS\Core\Resource\Collection\FileCollectionRegistry;
use TYPO3\CMS\Core\Resource\Collection\StaticFileCollection;
use TYPO3\CMS\Core\Resource\Exception as ResourceException;
use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * The files of file collections (`sys_file_collection`) as fluid_styled_content's
 * files processor lists them, limited to public storages: the references of a
 * static collection, the files of a folder (recursive if the collection says so)
 * or of a category, and of any other type the FileCollectionRegistry knows.
 *
 * @internal
 */
final readonly class FileCollections
{
    private const TABLE = 'sys_file_collection';

    public function __construct(
        private DataRepository $dataRepository,
        private PreviewOverlay $previewOverlay,
        private ConnectionPool $connectionPool,
        private FileCollectionRegistry $registry,
        private ResourceFactory $resourceFactory,
        private CacheDependencies $cacheDependencies,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * The files of the visible ones of the collections $uids, by collection uid.
     * Files of a collection that is not a static one come as references without
     * properties of their own.
     *
     * @param list<int> $uids
     * @return array<int, list<FileReference>>
     */
    public function files(array $uids): array
    {
        if ($uids === []) {
            return [];
        }

        // Hidden and scheduled collections reappear by an edit or when their time comes.
        foreach ($uids as $uid) {
            $this->cacheDependencies->addTag(self::TABLE . '_' . $uid);
        }
        $this->cacheDependencies->expireWithTable(self::TABLE);

        $files = [];
        $static = [];
        foreach ($this->dataRepository->findByIds(self::TABLE, $uids) as $uid => $row) {
            try {
                $collection = $this->registry->getFileCollectionClass((string)$row['type'])::create($row);
                if (!$collection instanceof AbstractFileCollection) {
                    continue;
                }
                if ($collection instanceof StaticFileCollection) {
                    // DataHandler flushes the page of a reference that is edited, added or shown.
                    $this->cacheDependencies->addTag('pageId_' . (int)$row['pid']);
                    $static[] = $uid;
                    continue;
                }
                if ($collection instanceof CategoryBasedFileCollection) {
                    // Categories are assigned on the metadata, or on the category itself.
                    $this->cacheDependencies->addTag('sys_file_metadata');
                    $this->cacheDependencies->addTag('sys_category');
                }
                $collection->loadContents();
                $files[$uid] = array_map(fn (mixed $file): FileReference => $file instanceof FileReference ? $file : $this->reference($file), $collection->getItems());
            } catch (ResourceException | \InvalidArgumentException $e) {
                // As the frontend does, a collection that can't be read lists no files.
                $this->logger->warning('File collection {uid} could not be read: {message}', ['uid' => $uid, 'message' => $e->getMessage()]);
            }
        }
        $files += $this->staticReferences($static);

        return array_map(static fn (array $references): array => array_values(array_filter(
            $references,
            static fn (FileReference $reference): bool => $reference->getOriginalFile()->getStorage()->isPublic(),
        )), $files);
    }

    /**
     * The references of static collections, read like TCA API reads those of a
     * file column: with the request's restrictions and workspace overlay.
     *
     * @param list<int> $uids
     * @return array<int, list<FileReference>>
     */
    private function staticReferences(array $uids): array
    {
        if ($uids === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->setRestrictions($this->previewOverlay->restrictions('sys_file_reference'));
        $rows = $queryBuilder->select('*')
            ->from('sys_file_reference')
            ->where(
                $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter(self::TABLE)),
                $queryBuilder->expr()->eq('fieldname', $queryBuilder->createNamedParameter('files')),
                $queryBuilder->expr()->in('uid_foreign', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)),
            )
            ->orderBy('sorting_foreign')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $rows = $this->previewOverlay->rows('sys_file_reference', $rows, false);
        // The workspace overlay can change the order.
        usort($rows, static fn (array $a, array $b): int => (int)$a['sorting_foreign'] <=> (int)$b['sorting_foreign']);

        $references = array_fill_keys($uids, []);
        foreach ($rows as $row) {
            try {
                $references[(int)$row['uid_foreign']][] = $this->resourceFactory->getFileReferenceObject((int)$row['uid'], $row);
            } catch (ResourceDoesNotExistException) {
                // Like FileRepository::findByRelation(): a reference to a missing file is left out.
            }
        }

        return $references;
    }

    /**
     * A reference to $file without properties of its own, so the file's metadata
     * applies, as for a reference without overrides.
     */
    private function reference(File $file): FileReference
    {
        return new FileReference(
            ['uid' => 0, 'uid_local' => $file->getUid(), 'title' => null, 'description' => null, 'alternative' => null, 'link' => null, 'crop' => null],
            $this->resourceFactory,
        );
    }
}
