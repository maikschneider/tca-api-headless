<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Processing;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Serializer\Processing\ColumnProcessorInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;

/**
 * Sends the backend layout the frontend uses for a page, like the TypoScript
 * getData "pagelayout": the page's own backend_layout, else the
 * backend_layout_next_level of the nearest ancestor that sets one; "none" for
 * -1 and "default" when nothing is set.
 *
 * @internal
 */
final readonly class BackendLayoutProcessor implements ColumnProcessorInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function process(mixed $value, ColumnDefinition $config, array $context): string
    {
        $layout = (string)$value;
        if ($layout === '' || $layout === '0') {
            // The rootline starts with the page itself; the page handler has read it already.
            $rootline = GeneralUtility::makeInstance(RootlineUtility::class, (int)($context['rawRow']['uid'] ?? 0))->get();
            foreach (\array_slice($rootline, 1) as $ancestor) {
                $layout = (string)($ancestor['backend_layout_next_level'] ?? '');
                if ($layout !== '' && $layout !== '0') {
                    break;
                }
            }
        }

        return match ($layout) {
            '-1' => 'none',
            '', '0' => 'default',
            default => $layout,
        };
    }
}
