<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content\Fixture;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Serializer\Processing\ColumnProcessorInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Sends a comma-separated text column as a list of strings.
 */
final class TagListProcessor implements ColumnProcessorInterface
{
    /**
     * @param array<string, mixed> $context
     * @return list<string>
     */
    public function process(mixed $value, ColumnDefinition $config, array $context): array
    {
        return GeneralUtility::trimExplode(',', (string)$value, true);
    }
}
