<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Processing;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\DataAccess\PreviewOverlay;
use MaikSchneider\TcaApi\Serializer\FileProcessing\FileProcessor;
use MaikSchneider\TcaApi\Serializer\Processing\ColumnProcessorInterface;
use MaikSchneider\TcaApiHeadless\FlexForm\FlexFormMappings;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Sends the FlexForm of a content element as the typed values its content
 * type's FlexFormMapping names, null for a content type without a mapping.
 * Never sends the stored XML or fields the mapping doesn't name.
 *
 * Invalid XML or a stored value that doesn't match the mapped type throws, so
 * TCA API logs the record and sends null (or fails with tca_api.debugMode).
 *
 * @internal
 */
final readonly class FlexFormProcessor implements ColumnProcessorInterface
{
    public function __construct(
        private FlexFormMappings $mappings,
        private LinkProcessor $linkProcessor,
        private RichTextProcessor $richTextProcessor,
        private ConnectionPool $connectionPool,
        private PreviewOverlay $previewOverlay,
        private ResourceFactory $resourceFactory,
        private FileProcessor $fileProcessor,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>|null
     * @throws \UnexpectedValueException when the stored FlexForm doesn't match the mapping
     */
    public function process(mixed $value, ColumnDefinition $config, array $context): ?array
    {
        $row = $context['rawRow'] ?? [];
        $contentType = (string)($row['CType'] ?? '');
        $fields = $this->mappings->fields($contentType);
        if ($fields === null) {
            return null;
        }

        $data = [];
        if (\is_string($value) && trim($value) !== '') {
            $data = GeneralUtility::xml2array($value);
            if (!\is_array($data)) {
                throw new \UnexpectedValueException(sprintf('The FlexForm of content type "%s" is no valid XML: %s', $contentType, $data), 1796990011);
            }
        }

        $values = [];
        foreach ($fields as $name => $field) {
            $node = $data['data'][$field['sheet']]['lDEF'][$field['path']] ?? null;
            $stored = \is_array($node) ? $node['vDEF'] ?? null : null;
            if ($node !== null && !\is_scalar($stored)) {
                throw $this->mismatch($contentType, $field, 'a single value');
            }
            $values[$name] = match ($field['type']) {
                'link' => $this->linkProcessor->process($stored, $config, $context),
                'richText' => $this->richTextProcessor->process((string)$stored, $config, $context),
                'files' => $this->files($stored === null ? '' : (string)$stored, $contentType, $field, $row, $config),
                default => $this->scalar($stored === null ? null : (string)$stored, $contentType, $field),
            };
        }

        return $values;
    }

    /**
     * @param array{path: string, type: string, values: list<string|int>|null} $field
     */
    private function scalar(?string $stored, string $contentType, array $field): string|int|float|bool|null
    {
        if ($stored === null || ($stored === '' && $field['type'] !== 'string')) {
            return null;
        }

        $value = match ($field['type']) {
            'integer' => MathUtility::canBeInterpretedAsInteger($stored) ? (int)$stored : throw $this->mismatch($contentType, $field, 'an integer'),
            'number' => is_numeric($stored) && is_finite((float)$stored) ? (float)$stored : throw $this->mismatch($contentType, $field, 'a number'),
            'boolean' => \in_array($stored, ['0', '1'], true) ? $stored === '1' : throw $this->mismatch($contentType, $field, 'a boolean'),
            default => $stored,
        };
        if ($field['values'] !== null && !\in_array($value, $field['values'], true)) {
            throw $this->mismatch($contentType, $field, 'one of the mapped values');
        }

        return $value;
    }

    /**
     * The file references of a FlexForm field, read like TCA API reads those of a
     * file column: with the request's restrictions and workspace overlay.
     *
     * The FlexForm stores the number of file references of a field.
     *
     * @param array{path: string, type: string, fileField: string} $field
     * @param array<string, mixed> $row
     * @return list<array<string, mixed>>
     */
    private function files(string $stored, string $contentType, array $field, array $row, ColumnDefinition $config): array
    {
        if ($stored === '' || $stored === '0') {
            return [];
        }
        if (!MathUtility::canBeInterpretedAsInteger($stored) || (int)$stored < 0) {
            throw $this->mismatch($contentType, $field, 'a number of files');
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->setRestrictions($this->previewOverlay->restrictions('sys_file_reference'));
        $rows = $queryBuilder->select('*')
            ->from('sys_file_reference')
            ->where(
                $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter('tt_content')),
                $queryBuilder->expr()->eq('fieldname', $queryBuilder->createNamedParameter($field['fileField'])),
                $queryBuilder->expr()->eq('uid_foreign', $queryBuilder->createNamedParameter((int)($row['_LOCALIZED_UID'] ?? $row['uid'] ?? 0), Connection::PARAM_INT)),
            )
            ->orderBy('sorting_foreign')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        $rows = $this->previewOverlay->rows('sys_file_reference', $rows, false);
        // The workspace overlay can change the order.
        usort($rows, static fn (array $a, array $b): int => (int)$a['sorting_foreign'] <=> (int)$b['sorting_foreign']);

        $files = [];
        foreach ($rows as $reference) {
            try {
                $files[] = $this->fileProcessor->process($this->resourceFactory->getFileReferenceObject((int)$reference['uid'], $reference), $config);
            } catch (ResourceDoesNotExistException) {
                // Like FileRepository::findByRelation(): a reference to a missing file is left out.
            }
        }

        return $files;
    }

    /**
     * @param array{path: string, type: string} $field
     */
    private function mismatch(string $contentType, array $field, string $expected): \UnexpectedValueException
    {
        return new \UnexpectedValueException(
            sprintf('FlexForm field "%s" of content type "%s" is not %s.', $field['path'], $contentType, $expected),
            1796990012,
        );
    }
}
