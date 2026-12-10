<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Processing;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Serializer\Processing\ColumnProcessorInterface;
use MaikSchneider\TcaApiHeadless\RichText\HtmlToPortableText;

/**
 * Sends a rich text column as Portable Text, typed as PortableText in the
 * OpenAPI document. Links resolve like link columns (see LinkProcessor); links
 * that don't resolve keep their text without annotation.
 */
final readonly class RichTextProcessor implements ColumnProcessorInterface
{
    public function __construct(
        private HtmlToPortableText $htmlToPortableText,
        private LinkProcessor $linkProcessor,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     * @return list<array<string, mixed>>
     */
    public function process(mixed $value, ColumnDefinition $config, array $context): array
    {
        return $this->htmlToPortableText->convert(
            (string)$value,
            fn (string $href): ?string => $this->linkProcessor->url($href, $config, $context),
        );
    }
}
