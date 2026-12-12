<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApiHeadless\Composition\PageDelivery;
use MaikSchneider\TcaApiHeadless\Http\PrivateJson;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use MaikSchneider\TcaApiHeadless\Search\SearchIndex;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;
use TYPO3\CMS\IndexedSearch\Lexer;
use TYPO3\CMS\IndexedSearch\Utility\IndexedSearchUtility;

/**
 * Search results of EXT:indexed_search for the pages of the request site in
 * the request language, with their frontend URLs. The query is closed: the
 * search words, a page of results and a section of the page tree; everything
 * else is fixed (see SearchIndex). Nothing is cached: the index changes with
 * every rendered page, and the results depend on the visitor's user groups.
 *
 * @internal
 */
final readonly class HeadlessSearchHandler implements OperationHandlerInterface
{
    public const RESOURCE = 'headless_search';

    public const MAX_QUERY_LENGTH = 200;

    public const MAX_WORDS = 10;

    public const DEFAULT_ITEMS_PER_PAGE = 10;

    public const MAX_ITEMS_PER_PAGE = 50;

    public const ERRORS = ['invalid_request', 'not_found'];

    private const EXCERPT_LENGTH = 200;

    private const EXCERPT_LEAD = 60;

    public function __construct(
        private SearchIndex $searchIndex,
        private PageDelivery $pageDelivery,
        private FrontendBase $frontendBase,
        private PrivateJson $json,
        private ApiRegistry $apiRegistry,
    ) {
    }

    public function supports(ServerRequestInterface $request, string $operation, ApiDefinition $config): bool
    {
        return $config->resourceName === self::RESOURCE;
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function handle(ServerRequestInterface $request, ApiDefinition $config): ResponseInterface
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage || $site->getSettings()->get('tca_api_headless.enabled', true) !== true) {
            return $this->json->error(404, 'not_found');
        }

        $parameters = $request->getQueryParams();
        $query = $parameters['q'] ?? null;
        $page = self::positiveInteger($parameters['page'] ?? '1');
        $itemsPerPage = self::positiveInteger($parameters['itemsPerPage'] ?? (string)self::DEFAULT_ITEMS_PER_PAGE);
        $section = isset($parameters['section']) ? self::positiveInteger($parameters['section']) : null;
        if (!\is_string($query) || trim($query) === '' || mb_strlen($query) > self::MAX_QUERY_LENGTH
            || $page === null || $itemsPerPage === null || $itemsPerPage > self::MAX_ITEMS_PER_PAGE
            || (isset($parameters['section']) && $section === null)
        ) {
            return $this->json->error(400, 'invalid_request');
        }

        $words = $this->words($query);
        $pages = $this->apiRegistry->get(HeadlessPageHandler::LOOKUP_RESOURCE);
        $found = $words === [] || $pages === null ? ['rows' => [], 'count' => 0] : $this->searchIndex->find(
            $words,
            $site->getRootPageId(),
            $language->getLanguageId(),
            $section,
            $page,
            $itemsPerPage,
            fn (int $pageUid): bool => $this->pageDelivery->isServedInRequestLanguage($pageUid, $request) && $this->hasType($pageUid, $pages->recordTypes),
        );
        $highlighted = array_values(array_unique(array_map(
            mb_strtolower(...),
            array_column(array_filter($words, static fn (array $word): bool => $word['oper'] !== 'AND NOT'), 'sword'),
        )));

        return $this->json->response(200, [
            'query' => $query,
            'words' => $highlighted,
            'totalItems' => $found['count'],
            'page' => $page,
            'itemsPerPage' => $itemsPerPage,
            'results' => array_map(fn (array $row): array => $this->result($row, $highlighted, $site, $language, $request), $found['rows']),
        ]);
    }

    /**
     * The search words like the indexed_search plugin splits them: quoted
     * phrases, the operators + (and), | (or) and - (not), words of at least
     * two characters, split and lower-cased by the indexer's lexer.
     *
     * @return list<array{sword: string, oper: string}>
     */
    private function words(string $query): array
    {
        $lexer = GeneralUtility::makeInstance(Lexer::class);
        $words = [];
        foreach (IndexedSearchUtility::getExplodedSearchString($query, 'AND', [['+', 'AND'], ['|', 'OR'], ['-', 'AND NOT']]) as $word) {
            $parts = str_contains($word['sword'], ' ') ? [$word['sword']] : $lexer->split2Words($word['sword']);
            foreach ($parts as $part) {
                $words[] = ['sword' => (string)$part, 'oper' => (string)$word['oper']];
            }
        }

        return \array_slice($words, 0, self::MAX_WORDS);
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $words
     * @return array{uid: int, title: string, url: string, excerpt: string, section: array{uid: int, title: string}|null}
     */
    private function result(array $row, array $words, Site $site, SiteLanguage $language, ServerRequestInterface $request): array
    {
        $pageUid = (int)$row['data_page_id'];
        $parameters = json_decode((string)($row['static_page_arguments'] ?? ''), true);
        $fullText = $this->searchIndex->getFullTextRowByPhash((string)$row['phash']);

        return [
            'uid' => $pageUid,
            'title' => (string)$row['item_title'],
            'url' => $this->frontendBase->pageUrl($pageUid, $site, $language, $request, '', \is_array($parameters) ? $parameters : []),
            'excerpt' => self::excerpt((string)($fullText['fulltextdata'] ?? ''), $words, (string)$row['item_description']),
            'section' => $this->section($pageUid, (int)$row['rl1']),
        ];
    }

    /**
     * Whether the page currently has a type that headless_pages delivers: the
     * index keeps a page that became a folder, for instance.
     *
     * @param list<string>|null $recordTypes
     */
    private function hasType(int $pageUid, ?array $recordTypes): bool
    {
        if ($recordTypes === null) {
            return true;
        }
        foreach (GeneralUtility::makeInstance(RootlineUtility::class, $pageUid)->get() as $page) {
            if ((int)$page['uid'] === $pageUid) {
                return \in_array((string)$page['doktype'], $recordTypes, true);
            }
        }

        return false;
    }

    /**
     * The page on the first level below the site root that the result is on or below.
     *
     * @return array{uid: int, title: string}|null
     */
    private function section(int $pageUid, int $sectionUid): ?array
    {
        if ($sectionUid === 0) {
            return null;
        }
        foreach (GeneralUtility::makeInstance(RootlineUtility::class, $pageUid)->get() as $page) {
            if ((int)$page['uid'] === $sectionUid) {
                return ['uid' => $sectionUid, 'title' => (string)$page['title']];
            }
        }

        return null;
    }

    /**
     * Plain text around the first search word in the indexed text, or the
     * start of the page description when the text does not contain one.
     *
     * @param list<string> $words
     */
    private static function excerpt(string $text, array $words, string $description): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        $position = null;
        foreach ($words as $word) {
            $found = mb_stripos($text, $word);
            if ($found !== false && ($position === null || $found < $position)) {
                $position = $found;
            }
        }
        if ($position === null) {
            $text = trim((string)preg_replace('/\s+/u', ' ', $description));
            $position = 0;
        }

        $start = max(0, $position - self::EXCERPT_LEAD);
        if ($start > 0) {
            // Start at a word.
            $space = mb_strpos($text, ' ', $start);
            $start = $space !== false && $space < $position ? $space + 1 : $start;
        }
        $excerpt = mb_substr($text, $start, self::EXCERPT_LENGTH);
        if ($start + self::EXCERPT_LENGTH < mb_strlen($text)) {
            // End at a word.
            $space = mb_strrpos($excerpt, ' ');
            $excerpt = ($space !== false && $space > $position - $start ? mb_substr($excerpt, 0, $space) : $excerpt) . '…';
        }

        return ($start > 0 ? '…' : '') . $excerpt;
    }

    private static function positiveInteger(mixed $value): ?int
    {
        return \is_string($value) && preg_match('/^[1-9]\d{0,8}\z/', $value) === 1 ? (int)$value : null;
    }
}
