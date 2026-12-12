<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Search;

use TYPO3\CMS\IndexedSearch\Domain\Repository\IndexSearchRepository;
use TYPO3\CMS\IndexedSearch\Type\MediaType;
use TYPO3\CMS\IndexedSearch\Type\SearchType;

/**
 * The search of the indexed_search plugin with fixed options: TYPO3 page
 * views (no other page types) of one site tree and language indexed while
 * rendering the frontend, part of
 * word, ranked by where the words appear. Results the visitor's frontend user
 * groups did not index, and pages the API does not deliver in the request
 * language, are left out before paging, so the count is exact.
 *
 * Core's repository is the same on TYPO3 13.4 and 14.3.
 *
 * @internal
 */
class SearchIndex extends IndexSearchRepository
{
    /** @var \Closure(int): bool */
    private \Closure $isDelivered;

    /** @var array<int, bool> */
    private array $delivered = [];

    /**
     * @param list<array{sword: string, oper: string}> $words
     * @param \Closure(int): bool $isDelivered whether the API delivers a page in the request language
     * @return array{rows: list<array<string, mixed>>, count: int}
     */
    public function find(array $words, int $rootPageId, int $languageId, ?int $section, int $page, int $itemsPerPage, \Closure $isDelivered): array
    {
        $this->isDelivered = $isDelivered;
        $this->delivered = [];
        $this->initialize(
            ['exactCount' => true],
            [
                'sections' => $section !== null ? 'rl1_' . $section : '',
                'searchType' => SearchType::PART_OF_WORD->value,
                'languageUid' => $languageId,
                'mediaType' => MediaType::INTERNAL_PAGES->value,
                'sortOrder' => 'rank_flag',
                'sortDesc' => true,
                'pointer' => $page - 1,
                'numberOfResults' => $itemsPerPage,
            ],
            [],
            $rootPageId,
        );
        // 0: pages indexed while rendering the frontend, no indexing configurations.
        $result = $this->doSearch($words, 0);
        if ($result === false) {
            return ['rows' => [], 'count' => 0];
        }
        $count = (int)$result['count'];

        // Core shows the last page for a page beyond it.
        return ['rows' => ($page - 1) * $itemsPerPage < $count ? array_values($result['resultRows']) : [], 'count' => $count];
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function checkResume(array $row): bool
    {
        // Other page types (typeNum) are no page view to link.
        if ((int)$row['data_page_type'] !== 0 || !parent::checkResume($row)) {
            return false;
        }
        $pageUid = (int)$row['data_page_id'];

        return $this->delivered[$pageUid] ??= ($this->isDelivered)($pageUid);
    }
}
