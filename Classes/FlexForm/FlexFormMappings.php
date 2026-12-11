<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\FlexForm;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Configuration\FlexForm\FlexFormTools;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * The FlexForm mappings by content type, checked against the data structure of
 * the content type: a mapping that names a field the data structure doesn't
 * have, or an unknown type, is rejected.
 *
 * @internal
 */
final class FlexFormMappings
{
    public const TYPES = ['string', 'integer', 'number', 'boolean', 'link', 'richText', 'files'];

    /** @var array<string, FlexFormMapping> */
    private array $mappings = [];

    /** @var array<string, array<string, array{path: string, type: string, values: list<string|int>|null, sheet: string, fileField: string}>> */
    private array $checked = [];

    /**
     * @param iterable<FlexFormMapping> $mappings
     */
    public function __construct(
        #[AutowireIterator(FlexFormMapping::TAG)]
        iterable $mappings,
        private readonly FlexFormTools $flexFormTools,
        private readonly TcaSchemaFactory $tcaSchemaFactory,
    ) {
        foreach ($mappings as $mapping) {
            $contentType = $mapping->contentType();
            if (isset($this->mappings[$contentType])) {
                throw new \InvalidArgumentException(sprintf('FlexForm of content type "%s" is mapped by both %s and %s.', $contentType, $this->mappings[$contentType]::class, $mapping::class), 1796990001);
            }
            $this->mappings[$contentType] = $mapping;
        }
    }

    /**
     * The mapped fields of a content type with the sheet they are stored in and,
     * for files, the field name of their file references; null without a mapping.
     *
     * @return array<string, array{path: string, type: string, values: list<string|int>|null, sheet: string, fileField: string}>|null
     * @throws \InvalidArgumentException when the mapping doesn't match the data structure
     */
    public function fields(string $contentType): ?array
    {
        $mapping = $this->mappings[$contentType] ?? null;
        if ($mapping === null) {
            return null;
        }

        return $this->checked[$contentType] ??= $this->check($mapping, $this->dataStructureFields($contentType));
    }

    /**
     * @param array<string, array{sheet: ?string, config: array<string, mixed>}> $dataStructure
     * @return array<string, array{path: string, type: string, values: list<string|int>|null, sheet: string, fileField: string}>
     */
    private function check(FlexFormMapping $mapping, array $dataStructure): array
    {
        if ($mapping->fields() === []) {
            throw new \InvalidArgumentException(sprintf('FlexForm mapping %s maps no field.', $mapping::class), 1796990003);
        }
        $fields = [];
        foreach ($mapping->fields() as $name => $field) {
            $fail = static fn (string $problem): \InvalidArgumentException => new \InvalidArgumentException(
                sprintf('FlexForm mapping %s, field "%s": %s', $mapping::class, $name, $problem),
                1796990002,
            );
            if (!\is_string($name) || preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $name) !== 1) {
                throw $fail('the output name must start with a letter and contain only letters, digits and underscores.');
            }
            $unknown = array_diff(array_keys($field), ['path', 'type', 'values']);
            if ($unknown !== []) {
                throw $fail(sprintf('unknown option(s) "%s".', implode('", "', $unknown)));
            }
            $path = $field['path'] ?? null;
            $definition = \is_string($path) ? $dataStructure[$path] ?? null : null;
            if ($definition === null) {
                throw $fail(sprintf('the data structure of content type "%s" has no field "%s".', $mapping->contentType(), \is_string($path) ? $path : ''));
            }
            if ($definition['sheet'] === null) {
                throw $fail(sprintf('the data structure of content type "%s" has the field "%s" on more than one sheet.', $mapping->contentType(), $path));
            }
            $type = $field['type'] ?? null;
            if (!\in_array($type, self::TYPES, true)) {
                throw $fail(sprintf('type must be one of %s.', implode(', ', self::TYPES)));
            }
            if ($type === 'files' && ($definition['config']['type'] ?? null) !== 'file') {
                throw $fail(sprintf('files need a field of type "file", "%s" is not.', $path));
            }
            $values = $field['values'] ?? null;
            $valueType = $type === 'integer' ? 'is_int' : 'is_string';
            if ($values !== null && (!\in_array($type, ['string', 'integer'], true) || !\is_array($values) || $values === [] || !array_is_list($values) || array_filter($values, static fn (mixed $value): bool => !$valueType($value)) !== [])) {
                throw $fail('values must be a non-empty list of strings for type string or of integers for type integer.');
            }
            $fields[$name] = [
                'path' => $path,
                'type' => $type,
                'values' => $values,
                'sheet' => $definition['sheet'],
                'fileField' => (string)($definition['config']['foreign_match_fields']['fieldname'] ?? $path),
            ];
        }

        return $fields;
    }

    /**
     * The fields of the content type's data structure, resolved like FormEngine
     * does; the sheet is null for a field defined on more than one sheet.
     *
     * @return array<string, array{sheet: ?string, config: array<string, mixed>}>
     */
    private function dataStructureFields(string $contentType): array
    {
        $fieldTca = $GLOBALS['TCA']['tt_content']['columns']['pi_flexform'] ?? [];
        $row = ['CType' => $contentType, 'list_type' => ''];
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            $schema = $this->tcaSchemaFactory->get('tt_content');
            // @phpstan-ignore arguments.count (TYPO3 14 finds the data structure of the record type in its schema)
            $identifier = $this->flexFormTools->getDataStructureIdentifier($fieldTca, 'tt_content', 'pi_flexform', $row, $schema);
            // @phpstan-ignore arguments.count (TYPO3 14 finds the data structure of the record type in its schema)
            $dataStructure = $this->flexFormTools->parseDataStructureByIdentifier($identifier, $schema);
        } else {
            $dataStructure = $this->flexFormTools->parseDataStructureByIdentifier(
                $this->flexFormTools->getDataStructureIdentifier($fieldTca, 'tt_content', 'pi_flexform', $row),
            );
        }

        $fields = [];
        foreach ($dataStructure['sheets'] ?? [] as $sheet => $sheetStructure) {
            foreach ($sheetStructure['ROOT']['el'] ?? [] as $path => $definition) {
                $fields[(string)$path] = [
                    'sheet' => isset($fields[(string)$path]) ? null : (string)$sheet,
                    'config' => (array)($definition['config'] ?? []),
                ];
            }
        }

        return $fields;
    }
}
