<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Navigation;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApiHeadless\Composition\RecordReader;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;

/**
 * Reads page trees for the navigation and for menu content elements.
 *
 * The tree is read breadth-first with one read per level. Like a frontend
 * menu, it leaves out pages hidden in menus, pages unavailable in the
 * request language and the page trees of other sites, with their subpages.
 * Spacers are left out unless asked for; they have no URL.
 *
 * @phpstan-type Levels list<array<int, array<int, array{array<string, mixed>, array<string, mixed>}>>>
 *
 * @internal
 */
final readonly class PageTree
{
    public const SPACER = '199';

    public function __construct(
        private RecordReader $recordReader,
        private PageRepository $pageRepository,
        private SiteFinder $siteFinder,
        private FrontendBase $frontendBase,
    ) {
    }

    /**
     * The subpages of $parentUids per level, $depth levels deep: by parent
     * uid, then by their own uid, the raw row and the entry with its URL.
     *
     * @param list<int> $parentUids
     * @return Levels
     */
    public function levels(ApiDefinition $config, array $parentUids, int $depth, ServerRequestInterface $request, Site $site, SiteLanguage $language, bool $spacers = false): array
    {
        $otherSiteRoots = $this->otherSiteRoots($site);

        $levels = [];
        while (\count($levels) < $depth && $parentUids !== []) {
            $nodes = [];
            foreach ($this->subpages($config, $parentUids, $request, $language, $otherSiteRoots, $spacers) as [$row, $node]) {
                $node['url'] = self::isSpacer($row) ? null : $this->frontendBase->pageUrl($row, $site, $language, $request);
                $nodes[(int)$row['pid']][(int)$row['uid']] = [$row, $node];
            }
            $levels[] = $nodes;
            $parentUids = array_keys(array_replace([], ...array_values($nodes)));
        }

        return $levels;
    }

    /**
     * Those of $parentUids that have subpages levels() would list, read together.
     *
     * @param list<int> $parentUids
     * @return array<int, true>
     */
    public function withSubpages(ApiDefinition $config, array $parentUids, ServerRequestInterface $request, Site $site, SiteLanguage $language, bool $spacers = false): array
    {
        $parents = [];
        foreach ($this->subpages($config, $parentUids, $request, $language, $this->otherSiteRoots($site), $spacers) as [$row]) {
            $parents[(int)$row['pid']] = true;
        }

        return $parents;
    }

    /**
     * The record types of the definition that are pages to link: all but spacers.
     *
     * @return list<string>|null
     */
    public static function linkableTypes(ApiDefinition $config): ?array
    {
        return $config->recordTypes === null ? null : array_values(array_diff($config->recordTypes, [self::SPACER]));
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function isSpacer(array $row): bool
    {
        return (string)($row['doktype'] ?? '') === self::SPACER;
    }

    /**
     * Whether a frontend menu shows the page, overlaid in the request language.
     *
     * @param array<string, mixed> $row
     */
    public function isInMenu(array $row, SiteLanguage $language, bool $includeNotInMenu = false): bool
    {
        return ($includeNotInMenu || !($row['nav_hide'] ?? false))
            && $this->pageRepository->isPageSuitableForLanguage($row, LanguageAspectFactory::createFromSiteLanguage($language));
    }

    /**
     * @return array<int, true>
     */
    public function otherSiteRoots(Site $site): array
    {
        $roots = [];
        foreach ($this->siteFinder->getAllSites() as $otherSite) {
            if ($otherSite->getIdentifier() !== $site->getIdentifier()) {
                $roots[$otherSite->getRootPageId()] = true;
            }
        }

        return $roots;
    }

    /**
     * @param list<int> $parentUids
     * @param array<int, true> $otherSiteRoots
     * @return list<array{array<string, mixed>, array<string, mixed>}>
     */
    private function subpages(ApiDefinition $config, array $parentUids, ServerRequestInterface $request, SiteLanguage $language, array $otherSiteRoots, bool $spacers): array
    {
        $read = $this->recordReader->readByPid($config, $parentUids, $request, recordTypes: $spacers ? null : self::linkableTypes($config));

        return array_values(array_filter(
            $read,
            fn (array $page): bool => $this->isInMenu($page[0], $language) && !isset($otherSiteRoots[(int)$page[0]['uid']]),
        ));
    }
}
