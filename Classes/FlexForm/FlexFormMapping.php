<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\FlexForm;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Maps the FlexForm (pi_flexform) of one content type to typed values. Only the
 * fields a mapping names are sent, under their output name; everything else
 * stored in the FlexForm stays on the server.
 *
 * Each field names the FlexForm field of the data structure (path) and the type
 * of its value:
 *
 * - string, integer, number, boolean: the value, or null when it is not stored;
 *   string and integer take an optional list of allowed values
 * - link: a link like LinkProcessor sends it, or null
 * - richText: Portable Text like RichTextProcessor sends it
 * - files: the files of a "file" field, a list like FileProcessor sends them
 */
#[AutoconfigureTag(FlexFormMapping::TAG)]
interface FlexFormMapping
{
    public const TAG = 'tca_api_headless.flexform_mapping';

    /**
     * The content type (CType) whose FlexForm this maps.
     */
    public function contentType(): string;

    /**
     * Fields by output name, each with "path", "type" and optionally "values".
     *
     * @return array<array-key, array<string, mixed>>
     */
    public function fields(): array;
}
