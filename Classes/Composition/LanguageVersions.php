<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A page in every language of its site, like the frontend's language menu.
 *
 * A version is available where the frontend serves the page in that
 * language: translated, or falling back along the language's fallback chain
 * as its fallback type and the page's translation settings allow.
 *
 * @internal
 */
final readonly class LanguageVersions
{
    public function __construct(
        private Context $context,
        private FrontendBase $frontendBase,
    ) {
    }

    /**
     * @return list<array{language: SiteLanguage, page: array<string, mixed>, url: ?string}> the page row in the
     *     language, and its absolute URL when the version is available
     */
    public function of(int $pageUid, Site $site, ServerRequestInterface $request): array
    {
        $pageRepository = $this->pageRepository($site);
        $defaultPage = $pageRepository->getPage($pageUid);
        if ($defaultPage === []) {
            return [];
        }

        $versions = [];
        foreach ($site->getLanguages() as $language) {
            [$page, $isAvailable] = $this->version($defaultPage, $language, $pageRepository);
            $versions[] = [
                'language' => $language,
                'page' => $page,
                'url' => $isAvailable ? $this->frontendBase->pageUrl($page, $site, $language, $request) : null,
            ];
        }

        return $versions;
    }

    /**
     * Whether the frontend serves the page in the language.
     */
    public function isAvailable(int $pageUid, Site $site, SiteLanguage $language): bool
    {
        $pageRepository = $this->pageRepository($site);
        $defaultPage = $pageRepository->getPage($pageUid);

        return $defaultPage !== [] && $this->version($defaultPage, $language, $pageRepository)[1];
    }

    /**
     * The page row in the language, as the frontend's page record: overlaid
     * along the language's fallback chain; empty for a page not found.
     *
     * @return array<string, mixed>
     */
    public function page(int $pageUid, Site $site, SiteLanguage $language): array
    {
        $pageRepository = $this->pageRepository($site);
        $defaultPage = $pageRepository->getPage($pageUid);

        return $defaultPage === [] ? [] : $this->version($defaultPage, $language, $pageRepository)[0];
    }

    private function pageRepository(Site $site): PageRepository
    {
        $context = clone $this->context;
        $context->setAspect('language', LanguageAspectFactory::createFromSiteLanguage($site->getDefaultLanguage()));

        return GeneralUtility::makeInstance(PageRepository::class, $context);
    }

    /**
     * @param array<string, mixed> $defaultPage
     * @return array{array<string, mixed>, bool} the page row in the language, and whether it is available
     */
    private function version(array $defaultPage, SiteLanguage $language, PageRepository $pageRepository): array
    {
        $languageAspect = LanguageAspectFactory::createFromSiteLanguage($language);
        $page = $language->getLanguageId() === 0 ? $defaultPage : $pageRepository->getPageOverlay($defaultPage, $languageAspect);

        return [$page, $pageRepository->isPageSuitableForLanguage($page, $languageAspect)];
    }

    /**
     * The hreflang alternates of the page as the frontend renders EXT:seo's:
     * translated versions without a canonical URL of their own, x-default for
     * the default language, and none for a single alternate.
     *
     * @return list<array{hreflang: string, href: string}>
     */
    public function alternates(int $pageUid, Site $site, ServerRequestInterface $request): array
    {
        $alternates = [];
        foreach ($this->of($pageUid, $site, $request) as ['language' => $language, 'page' => $page, 'url' => $url]) {
            if ($url !== null && ($language->getLanguageId() === 0 || isset($page['_LOCALIZED_UID'])) && empty($page['canonical_link'])) {
                $alternates[$language->getHreflang()] = $url;
            }
        }
        if (\count($alternates) < 2) {
            return [];
        }
        $defaultHreflang = $site->getDefaultLanguage()->getHreflang();
        if (isset($alternates[$defaultHreflang])) {
            $alternates['x-default'] = $alternates[$defaultHreflang];
        }

        $list = [];
        foreach ($alternates as $hreflang => $href) {
            $list[] = ['hreflang' => (string)$hreflang, 'href' => $href];
        }

        return $list;
    }
}
