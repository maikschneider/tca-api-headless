<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Processing;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Serializer\Processing\ColumnProcessorInterface;

/**
 * Unset gallery dimensions are zero on both supported core versions.
 *
 * @internal
 */
final readonly class ImageDimensionProcessor implements ColumnProcessorInterface
{
    /** @param array<string, mixed> $context */
    public function process(mixed $value, ColumnDefinition $config, array $context): int
    {
        return (int)$value;
    }
}
