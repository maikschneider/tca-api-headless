<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Routing;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Serializer\Processing\LinkLanguageResolver;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\Composition\PageAccess;
use MaikSchneider\TcaApiHeadless\Processing\LinkProcessor;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\LinkHandling\LinkService;
use TYPO3\CMS\Core\LinkHandling\TypoLinkCodecService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\MathUtility;

/**
 * Where link pages and shortcuts lead, as the frontend resolves them before it
 * redirects: {uid, url} of a page the requesting site delivers, {uid: null,
 * url} of a URL (an external link, or a page of another site), or null when
 * nothing is to be delivered there.
 *
 * Shortcuts follow their shortcut mode like PageRepository::resolveShortcutPage()
 * of the TYPO3 version, link pages their link ("url" on TYPO3 13, "link" on 14),
 * hop by hop until a page that is neither, as the visitor is redirected.
 * All pages go together, one hop at a time: the queries depend on the length
 * of the chains, not on the number of pages.
 *
 * @internal
 */
final readonly class PageTargets
{
    /** Like core, a chain ends after 20 hops: the 21st page it reaches must not lead on. */
    private const MAX_HOPS = 20;

    /** TYPO3 13 only; 14 dropped the mode. */
    private const SHORTCUT_MODE_RANDOM_SUBPAGE = 2;

    private const EXCLUDED_SUBPAGE_DOKTYPES = [
        PageRepository::DOKTYPE_SPACER,
        PageRepository::DOKTYPE_SYSFOLDER,
        PageRepository::DOKTYPE_BE_USER_SECTION,
    ];

    public function __construct(
        private Context $context,
        private SiteFinder $siteFinder,
        private PageAccess $pageAccess,
        private FrontendBase $frontendBase,
        private CacheDependencies $cacheDependencies,
        private LinkProcessor $linkProcessor,
        private LinkLanguageResolver $linkLanguageResolver,
        private TypoLinkCodecService $typoLinkCodec,
        private LinkService $linkService,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $pages link pages and shortcuts in the request language
     * @param list<string>|null $recordTypes the doktypes the requesting site delivers
     * @return array<int, array{uid: ?int, url: string}|null> by uid of $pages
     */
    public function resolve(array $pages, ?array $recordTypes, ServerRequestInterface $request, Site $site, SiteLanguage $language): array
    {
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class, $this->context);
        $targets = [];
        $reached = [];
        $visited = [];
        $readUids = [];
        $readParents = [];
        // By uid of the page that leads there: the pages to follow, then what to read for the next ones.
        $pending = [];
        foreach ($pages as $page) {
            $pending[(int)$page['uid']] = $page;
        }
        $byUid = [];
        $parentOf = [];
        $subpagesOf = [];
        $choosing = [];
        // The section of the last link to a page on the way.
        $fragments = [];

        // A hop may take up to three reads: a parent or the subpages, then what core's menu checks of them.
        for ($read = 0; $read < 3 * (self::MAX_HOPS + 1); $read++) {
            foreach ($pending as $origin => $page) {
                if ($page === null || isset($visited[$origin][(int)$page['uid']])) {
                    $targets[$origin] = null;
                    continue;
                }
                $visited[$origin][(int)$page['uid']] = true;
                $step = $this->step($page, $request);
                if ($step !== null && \count($visited[$origin]) > self::MAX_HOPS + 1) {
                    $targets[$origin] = null;
                } elseif ($step === null) {
                    $reached[$origin] = $page;
                } elseif (\is_string($step)) {
                    $targets[$origin] = ['uid' => null, 'url' => $step];
                } elseif ($step === []) {
                    $targets[$origin] = null;
                } elseif (isset($step['subpagesOf'])) {
                    $subpagesOf[$origin] = [$step['subpagesOf'], $step['random'] ?? false];
                } elseif ($step['parent'] ?? false) {
                    $parentOf[$origin] = $step['uid'];
                } else {
                    $byUid[$origin] = $step['uid'];
                    if (isset($step['fragment'])) {
                        $fragments[$origin] = $step['fragment'];
                    }
                }
            }
            $pending = [];
            if ($byUid === [] && $parentOf === [] && $subpagesOf === [] && $choosing === []) {
                break;
            }

            $uids = [...array_values($byUid), ...array_values($parentOf)];
            $parents = array_column($subpagesOf, 0);
            foreach ($choosing as [$candidates]) {
                foreach (array_filter(array_map($this->menuCheck(...), $candidates), \is_array(...)) as $check) {
                    if (isset($check['subpagesOf'])) {
                        $parents[] = $check['subpagesOf'];
                    } else {
                        $uids[] = $check['uid'];
                    }
                }
            }
            $uids = array_values(array_unique(array_filter($uids)));
            $parents = array_values(array_unique(array_filter($parents)));
            array_push($readUids, ...$uids);
            array_push($readParents, ...$parents);
            $rows = $uids !== [] ? $pageRepository->getMenuForPages($uids, '*', 'sorting', '', false) : [];
            $subpages = [];
            if ($parents !== []) {
                $clause = 'AND pages.doktype NOT IN (' . implode(',', self::EXCLUDED_SUBPAGE_DOKTYPES) . ')';
                foreach ($pageRepository->getMenu($parents, '*', 'sorting', $clause, false) as $row) {
                    $subpages[(int)$row['pid']][] = $row;
                }
            }

            foreach ($byUid as $origin => $uid) {
                $pending[$origin] = $rows[$uid] ?? null;
            }
            $byUid = [];
            foreach ($parentOf as $origin => $uid) {
                if (isset($rows[$uid])) {
                    $byUid[$origin] = (int)$rows[$uid]['pid'];
                } else {
                    $targets[$origin] = null;
                }
            }
            $parentOf = [];
            foreach ($choosing as $origin => [$candidates, $random]) {
                $pending[$origin] = $this->choose($candidates, $random, $rows, $subpages);
            }
            $choosing = [];
            foreach ($subpagesOf as $origin => [$parent, $random]) {
                $candidates = $subpages[$parent] ?? [];
                if (array_filter(array_map($this->menuCheck(...), $candidates), \is_array(...)) !== []) {
                    $choosing[$origin] = [$candidates, $random];
                } else {
                    $pending[$origin] = $this->choose($candidates, $random, [], []);
                }
            }
            $subpagesOf = [];
        }
        foreach (array_keys($pending + $byUid + $parentOf + $subpagesOf + $choosing) as $origin) {
            $targets[$origin] ??= null;
        }

        $this->expireWith($readUids, $readParents);

        return $this->pageTargets($reached, $fragments, $recordTypes, $request, $site, $language) + $targets;
    }

    /**
     * Whether a page leads elsewhere and has a target: a link page or a shortcut.
     *
     * @param array<string, mixed> $page
     */
    public static function leadsElsewhere(array $page): bool
    {
        return \in_array((int)($page['doktype'] ?? 0), [PageRepository::DOKTYPE_LINK, PageRepository::DOKTYPE_SHORTCUT], true);
    }

    /**
     * The OpenAPI schema of a target.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'uid' => [
                    'type' => ['integer', 'null'],
                    'description' => 'uid of the target page in the default language; null for a URL outside the site: an external link or a page of another site.',
                ],
                'url' => ['type' => 'string', 'format' => 'uri', 'description' => 'Absolute URL the frontend leads to, a page in the request language.'],
            ],
            'required' => ['uid', 'url'],
            'additionalProperties' => false,
        ];
    }

    /**
     * The OpenAPI property of a target, typed by the schema $schemaName.
     *
     * @return array<string, mixed>
     */
    public static function property(string $schemaName): array
    {
        return [
            'description' => 'Only on link pages and shortcuts (doktype 3, 4): where the frontend leads, or null when nothing there is delivered.',
            'oneOf' => [['$ref' => '#/components/schemas/' . $schemaName], ['type' => 'null']],
        ];
    }

    /**
     * Where a page leads on: a lookup of the next page, a URL, [] for nowhere,
     * or null for a page that leads nowhere else, the target.
     *
     * @param array<string, mixed> $page
     * @return array{uid: int, parent?: true, fragment?: string}|array{subpagesOf: int, random?: bool}|string|array{}|null
     */
    private function step(array $page, ServerRequestInterface $request): array|string|null
    {
        $isV13 = (new Typo3Version())->getMajorVersion() < 14;
        $uid = (int)$page['uid'];
        if ((int)$page['doktype'] === PageRepository::DOKTYPE_LINK) {
            return $this->link($page, $isV13, $request);
        }
        if ((int)$page['doktype'] !== PageRepository::DOKTYPE_SHORTCUT) {
            return null;
        }

        $mode = (int)$page['shortcut_mode'];
        $selected = (int)$page['shortcut'];
        if ($mode === PageRepository::SHORTCUT_MODE_PARENT_PAGE) {
            return $selected > 0 && $selected !== $uid ? ['uid' => $selected, 'parent' => true] : ['uid' => (int)$page['pid']];
        }
        if ($isV13) {
            return \in_array($mode, [PageRepository::SHORTCUT_MODE_FIRST_SUBPAGE, self::SHORTCUT_MODE_RANDOM_SUBPAGE], true)
                ? ['subpagesOf' => $selected ?: $uid, 'random' => $mode === self::SHORTCUT_MODE_RANDOM_SUBPAGE]
                : ['uid' => $selected];
        }

        return $mode !== PageRepository::SHORTCUT_MODE_FIRST_SUBPAGE && $selected > 0 ? ['uid' => $selected] : ['subpagesOf' => $selected ?: $uid];
    }

    /**
     * The subpage a shortcut leads to: the first, or on TYPO3 13 a random one,
     * of those core's menu read keeps, see menuCheck().
     *
     * @param list<array<string, mixed>> $candidates
     * @param array<int, array<string, mixed>> $rows the pages read for the checks, by uid
     * @param array<int, list<array<string, mixed>>> $subpages the subpages read for the checks, by parent uid
     * @return array<string, mixed>|null
     */
    private function choose(array $candidates, bool $random, array $rows, array $subpages): ?array
    {
        $valid = array_values(array_filter($candidates, function (array $page) use ($rows, $subpages): bool {
            $check = $this->menuCheck($page);
            if (\is_bool($check)) {
                return $check;
            }
            if (isset($check['subpagesOf'])) {
                return ($subpages[$check['subpagesOf']] ?? []) !== [];
            }
            $row = $rows[$check['uid']] ?? null;

            return $row !== null && (($check['anyDoktype'] ?? false) || !\in_array((int)$row['doktype'], self::EXCLUDED_SUBPAGE_DOKTYPES, true));
        }));
        if ($valid === []) {
            return null;
        }

        return $valid[$random ? random_int(0, \count($valid) - 1) : 0];
    }

    /**
     * Whether core's menu read, which picks a shortcut's subpage, keeps a
     * subpage: a shortcut only with a visible first hop (a page that is no
     * spacer, folder or backend user section, or a subpage), on TYPO3 14 a
     * link page only with a link, to a visible page. A page to read decides.
     *
     * @param array<string, mixed> $page
     * @return bool|array{uid: int, anyDoktype?: true}|array{subpagesOf: int}
     */
    private function menuCheck(array $page): bool|array
    {
        $isV13 = (new Typo3Version())->getMajorVersion() < 14;
        if (!$isV13 && (int)$page['doktype'] === PageRepository::DOKTYPE_LINK) {
            $link = trim((string)($page['link'] ?? ''));
            try {
                $details = $link !== '' ? $this->linkService->resolve($this->typoLinkCodec->decode($link)['url']) : [];
            } catch (\Exception) {
                return false;
            }
            if ($details === []) {
                return false;
            }
            $pageUid = $details['pageuid'] ?? 'current';
            if (($details['type'] ?? '') !== LinkService::TYPE_PAGE || $pageUid === 'current') {
                return true;
            }

            return ['uid' => (int)$pageUid, 'anyDoktype' => true];
        }
        if ((int)$page['doktype'] !== PageRepository::DOKTYPE_SHORTCUT) {
            return true;
        }

        $mode = (int)$page['shortcut_mode'];
        $selected = (int)$page['shortcut'];

        return match (true) {
            $mode === PageRepository::SHORTCUT_MODE_NONE => $selected > 0 ? ['uid' => $selected] : false,
            $mode === PageRepository::SHORTCUT_MODE_PARENT_PAGE => ['uid' => (int)$page['pid']],
            $isV13 && !\in_array($mode, [PageRepository::SHORTCUT_MODE_FIRST_SUBPAGE, self::SHORTCUT_MODE_RANDOM_SUBPAGE], true) => false,
            default => ['subpagesOf' => $selected ?: (int)$page['uid']],
        };
    }

    /**
     * TYPO3 14 follows a link to a page, keeping its section; any other link is a URL.
     *
     * @param array<string, mixed> $page a link page
     * @return array{uid: int, fragment: string}|string|array{}
     */
    private function link(array $page, bool $isV13, ServerRequestInterface $request): array|string
    {
        $url = $this->typoLinkCodec->decode(trim((string)($isV13 ? ($page['url'] ?? '') : ($page['link'] ?? ''))))['url'];
        if ($url === '') {
            return [];
        }
        if (!$isV13) {
            try {
                $details = $this->linkService->resolve($url);
            } catch (\Exception) {
                return [];
            }
            if (($details['type'] ?? '') === LinkService::TYPE_PAGE) {
                $pageUid = $details['pageuid'] ?? 0;
                // Like a page link of the frontend, a content element uid as section becomes its anchor.
                $fragment = (string)($details['fragment'] ?? '');
                $fragment = MathUtility::canBeInterpretedAsInteger($fragment) ? 'c' . $fragment : $fragment;

                return $pageUid !== 'current' && (int)$pageUid > 0 ? ['uid' => (int)$pageUid, 'fragment' => $fragment] : [];
            }
        }

        return $this->linkProcessor->url($url, new ColumnDefinition(null), ['request' => $request]) ?? [];
    }

    /**
     * The pages the chains end on, if delivered: by the requesting site in the
     * request language, or as a URL by another site, like a link to it.
     *
     * @param array<int, array<string, mixed>> $reached by uid of the page that leads there
     * @param array<int, string> $fragments the sections of the URLs, by uid of the page that leads there
     * @param list<string>|null $recordTypes
     * @return array<int, array{uid: ?int, url: string}|null>
     */
    private function pageTargets(array $reached, array $fragments, ?array $recordTypes, ServerRequestInterface $request, Site $site, SiteLanguage $language): array
    {
        $uids = array_values(array_unique(array_map(static fn (array $page): int => (int)$page['uid'], $reached)));
        $rootlines = $uids !== [] ? $this->pageAccess->rootlines($uids, 0) : [];
        $local = [];
        $siteRoots = [];
        foreach ($this->siteFinder->getAllSites() as $candidate) {
            $siteRoots[$candidate->getRootPageId()] = $candidate;
        }
        $languageAspect = LanguageAspectFactory::createFromSiteLanguage($language);

        $targets = [];
        $remote = [];
        foreach ($reached as $origin => $page) {
            $uid = (int)$page['uid'];
            $targetSite = null;
            foreach ($rootlines[$uid] ?? [] as $ancestor) {
                if (isset($siteRoots[$ancestor])) {
                    $targetSite = $siteRoots[$ancestor];
                    break;
                }
            }
            $targets[$origin] = null;
            if ($targetSite === null) {
                continue;
            }

            if ($targetSite->getIdentifier() === $site->getIdentifier()) {
                if (($recordTypes === null || \in_array((string)$page['doktype'], $recordTypes, true))
                    && GeneralUtility::makeInstance(PageRepository::class, $this->context)->isPageSuitableForLanguage($page, $languageAspect)
                ) {
                    $targets[$origin] = ['uid' => $uid, 'url' => $this->frontendBase->pageUrl($page, $site, $language, $request, $fragments[$origin] ?? '')];
                    $local[$origin] = $uid;
                }
                continue;
            }
            // Another site's page is only linked, like the frontend links it: any page type but spacers, folders and backend user sections.
            $targetLanguage = $this->linkLanguageResolver->resolve($targetSite, $request);
            if ($targetLanguage !== null && !\in_array((int)$page['doktype'], self::EXCLUDED_SUBPAGE_DOKTYPES, true)) {
                $remote[$targetSite->getIdentifier() . ':' . $targetLanguage->getLanguageId()][$origin] = [$page, $targetSite, $targetLanguage];
            }
        }

        if ($local !== [] && $language->getLanguageId() > 0) {
            $accessible = $this->pageAccess->rootlines(array_values(array_unique($local)), $language->getLanguageId());
            foreach ($local as $origin => $uid) {
                if (!isset($accessible[$uid])) {
                    $targets[$origin] = null;
                }
            }
        }
        foreach ($remote as $links) {
            $otherLanguage = reset($links)[2];
            $uids = array_values(array_unique(array_map(static fn (array $link): int => (int)$link[0]['uid'], $links)));
            // A language id shared by two sites may have different fallbacks.
            $pages = $this->pagesIn($uids, $otherLanguage);
            $accessible = $otherLanguage->getLanguageId() > 0 ? $this->pageAccess->rootlines($uids, $otherLanguage->getLanguageId()) : $rootlines;
            foreach ($links as $origin => [$page, $targetSite, $targetLanguage]) {
                $uid = (int)$page['uid'];
                $page = $pages[$uid] ?? null;
                if ($page !== null && isset($accessible[$uid])
                    && GeneralUtility::makeInstance(PageRepository::class, $this->context)->isPageSuitableForLanguage($page, LanguageAspectFactory::createFromSiteLanguage($targetLanguage))
                ) {
                    $targets[$origin] = ['uid' => null, 'url' => $this->frontendBase->pageUrl($page, $targetSite, $targetLanguage, $request, $fragments[$origin] ?? '')];
                }
            }
        }

        return $targets;
    }

    /**
     * Pages in a language, by uid.
     *
     * @param array<int> $uids
     * @return array<int, array<string, mixed>>
     */
    private function pagesIn(array $uids, SiteLanguage $language): array
    {
        $context = clone $this->context;
        $context->setAspect('language', LanguageAspectFactory::createFromSiteLanguage($language));

        return GeneralUtility::makeInstance(PageRepository::class, $context)->getMenuForPages(array_values(array_unique($uids)), '*', 'sorting', '', false);
    }

    /**
     * A cached response expires when one of the pages the chains read, or a
     * subpage of a page whose subpages they read, starts or ends. Edits of
     * pages flush it anyway: the response carries the tag of the pages table.
     *
     * @param list<int> $uids
     * @param list<int> $parents
     */
    private function expireWith(array $uids, array $parents): void
    {
        $this->cacheDependencies->expireWithPages(array_values(array_unique(array_filter($uids))), array_values(array_unique($parents)));
    }
}
