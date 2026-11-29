<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Composition;

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\LanguageAspectFactory;
use TYPO3\CMS\Core\Domain\Repository\PageRepository;
use TYPO3\CMS\Core\Routing\RouterInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * A page in every language of its site, like the frontend's language menu.
 *
 * A version is available where the frontend serves the page in that
 * language: translated, or falling back along the language's fallback chain
 * as its fallback type and the page's translation settings allow.
 */
final readonly class LanguageVersions
{
    public function __construct(
        private Context $context,
    ) {
    }

    /**
     * @return list<array{language: SiteLanguage, page: array<string, mixed>, url: ?string}> the page row in the
     *     language, and its absolute URL when the version is available
     */
    public function of(int $pageUid, Site $site): array
    {
        $context = clone $this->context;
        $context->setAspect('language', LanguageAspectFactory::createFromSiteLanguage($site->getDefaultLanguage()));
        $pageRepository = GeneralUtility::makeInstance(PageRepository::class, $context);
        $defaultPage = $pageRepository->getPage($pageUid);
        if ($defaultPage === []) {
            return [];
        }

        $versions = [];
        foreach ($site->getLanguages() as $languageId => $language) {
            $languageAspect = LanguageAspectFactory::createFromSiteLanguage($language);
            $page = $languageId === 0 ? $defaultPage : $pageRepository->getPageOverlay($defaultPage, $languageAspect);
            $versions[] = [
                'language' => $language,
                'page' => $page,
                'url' => $pageRepository->isPageSuitableForLanguage($page, $languageAspect)
                    // The router takes a page row in the requested language as it is, without reading the page again.
                    ? (string)$site->getRouter()->generateUri($page, ['_language' => $language], '', RouterInterface::ABSOLUTE_URL)
                    : null,
            ];
        }

        return $versions;
    }

    /**
     * The hreflang alternates of the page as the frontend renders EXT:seo's:
     * translated versions without a canonical URL of their own, x-default for
     * the default language, and none for a single alternate.
     *
     * @return list<array{hreflang: string, href: string}>
     */
    public function alternates(int $pageUid, Site $site): array
    {
        $alternates = [];
        foreach ($this->of($pageUid, $site) as ['language' => $language, 'page' => $page, 'url' => $url]) {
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
