<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use TYPO3\CMS\Backend\View\BackendLayout\BackendLayout;
use TYPO3\CMS\Backend\View\BackendLayoutView;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Names the content columns of a page. A page with a backend layout, its own
 * or inherited through backend_layout_next_level, uses the identifiers of the
 * layout's columns; a page without one, and a layout column without an
 * identifier, uses the site setting tca_api_headless.regions ("colPos:name").
 * The columns of a b13/container grid are named on their own, see
 * containerRegionsOf().
 *
 * @internal
 */
final readonly class RegionMapper
{
    private const DEFAULT_LAYOUT = 'default';

    public function __construct(
        private BackendLayoutView $backendLayoutView,
    ) {
    }

    /**
     * @return array<int, string> region name by colPos, in the order of the layout
     */
    public function regionsOf(int $pageUid, Site $site): array
    {
        return $this->regionsOfLayout(
            $this->backendLayoutView->getBackendLayoutForPage($pageUid),
            $this->siteRegions($site),
        );
    }

    /**
     * The regions of a b13/container content type: the identifier of each
     * grid column, or its colPos where it has none. Null for other types.
     *
     * @return array<int, string>|null region name by colPos, in the order of the grid
     */
    public static function containerRegionsOf(string $cType): ?array
    {
        $grid = $GLOBALS['TCA']['tt_content']['containerConfiguration'][$cType]['grid'] ?? null;
        if (!\is_array($grid)) {
            return null;
        }

        $regions = [];
        foreach ($grid as $row) {
            foreach (\is_array($row) ? $row : [] as $column) {
                if (!\is_array($column) || !MathUtility::canBeInterpretedAsInteger($column['colPos'] ?? null)) {
                    continue;
                }
                $name = trim((string)($column['identifier'] ?? ''));
                $regions[(int)$column['colPos']] = $name !== '' ? $name : (string)(int)$column['colPos'];
            }
        }

        return $regions;
    }

    /**
     * Takes a nullable layout because TYPO3 13 returns null when not even the
     * default layout resolves; TYPO3 14 throws instead.
     *
     * @param array<int, string> $siteRegions
     * @return array<int, string>
     */
    private function regionsOfLayout(?BackendLayout $layout, array $siteRegions): array
    {
        if ($layout === null || $layout->getIdentifier() === self::DEFAULT_LAYOUT) {
            return $siteRegions;
        }

        $rows = $this->backendLayoutView->parseStructure($layout)['__config']['backend_layout.']['rows.'] ?? [];
        ksort($rows);

        $regions = [];
        foreach ($rows as $row) {
            foreach ($row['columns.'] ?? [] as $column) {
                if (!isset($column['colPos']) || $column['colPos'] === '') {
                    continue;
                }
                $colPos = (int)$column['colPos'];
                $name = trim((string)($column['identifier'] ?? ''));
                $name = $name !== '' ? $name : ($siteRegions[$colPos] ?? '');
                if ($name !== '') {
                    $regions[$colPos] = $name;
                }
            }
        }

        return $regions;
    }

    /**
     * @return array<int, string>
     */
    private function siteRegions(Site $site): array
    {
        $regions = [];
        foreach ((array)$site->getSettings()->get('tca_api_headless.regions', []) as $entry) {
            $entry = (string)$entry;
            [$colPos, $name] = array_map(trim(...), explode(':', $entry, 2)) + [1 => ''];
            if (!MathUtility::canBeInterpretedAsInteger($colPos) || $name === '') {
                throw new \UnexpectedValueException(sprintf(
                    'Site "%s": tca_api_headless.regions entry "%s" must be "colPos:name".',
                    $site->getIdentifier(),
                    $entry,
                ), 1795454001);
            }
            $regions[(int)$colPos] = $name;
        }

        return $regions;
    }
}
