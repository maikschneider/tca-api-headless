<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\PageTitle;

use MaikSchneider\TcaApiHeadless\Composition\LanguageVersions;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Routing\PageArguments;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Core\Utility\RootlineUtility;
use TYPO3\CMS\Frontend\Page\PageInformation;

/**
 * The title of a page: the first title a page title provider returns, and
 * the document title (<title>) that joins it with the website title of the
 * site language like the frontend, by site settings instead of TypoScript.
 *
 * Providers run without the frontend renderer. Their request carries the
 * site, the language, the route arguments ("routing", also as query
 * parameters) and the page ("frontend.page.information"), but no TypoScript
 * and no plugin output: a provider that relies on them fails explicitly.
 *
 * @internal
 */
final readonly class PageTitle
{
    public function __construct(
        private PageTitleProviders $providers,
        private LanguageVersions $languageVersions,
    ) {
    }

    /**
     * @param PageArguments|null $routing the route of the URL, null for the page itself
     * @return array{page: string, document: string}
     * @throws \RuntimeException when a provider fails
     */
    public function of(int $pageUid, ServerRequestInterface $request, ?PageArguments $routing = null): array
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            throw new \RuntimeException('A page title needs the site and language of the request.', 1797100002);
        }

        $routing ??= new PageArguments($pageUid, '0', []);
        $pageInformation = new PageInformation();
        $pageInformation->setId($pageUid);
        $pageInformation->setPageRecord($this->languageVersions->page($pageUid, $site, $language));
        $pageInformation->setRootLine(GeneralUtility::makeInstance(RootlineUtility::class, $pageUid)->get());
        $providerRequest = $request
            ->withQueryParams($routing->getArguments())
            ->withAttribute('routing', $routing)
            ->withAttribute('frontend.page.information', $pageInformation);

        $pageTitle = '';
        foreach ($this->providers->ordered() as $identifier => $provider) {
            try {
                // @phpstan-ignore function.alreadyNarrowedType (TYPO3 13's interface has no setRequest(); its PageTitleProviderManager checks the same)
                if (method_exists($provider, 'setRequest')) {
                    $provider->setRequest($providerRequest);
                }
                $pageTitle = $provider->getTitle();
            } catch (\Throwable $exception) {
                throw new \RuntimeException(\sprintf(
                    'Page title provider "%s" (%s) failed: %s The API runs providers without the frontend renderer: '
                    . 'their request has the site, language, route arguments and page, but no TypoScript or plugin output.',
                    $identifier,
                    $provider::class,
                    $exception->getMessage(),
                ), 1797100003, $exception);
            }
            if ($pageTitle !== '') {
                break;
            }
        }

        return ['page' => $pageTitle, 'document' => $this->document($pageTitle, $site, $language)];
    }

    /**
     * Joins the page title with the website title like the frontend; the
     * separator only stands between two titles.
     */
    private function document(string $pageTitle, Site $site, SiteLanguage $language): string
    {
        $websiteTitle = self::websiteTitle($site, $language);
        if ($pageTitle === '' || $websiteTitle === '') {
            return $pageTitle . $websiteTitle;
        }

        $settings = $site->getSettings();
        $separator = (string)$settings->get('tca_api_headless.pageTitle.separator', ': ');

        return $settings->get('tca_api_headless.pageTitle.titleFirst', false)
            ? $pageTitle . $separator . $websiteTitle
            : $websiteTitle . $separator . $pageTitle;
    }

    /**
     * The website title of the language, else of the site; empty without one.
     */
    public static function websiteTitle(Site $site, SiteLanguage $language): string
    {
        $websiteTitle = trim($language->getWebsiteTitle());

        return $websiteTitle !== '' ? $websiteTitle : trim((string)($site->getConfiguration()['websiteTitle'] ?? ''));
    }

    /**
     * The OpenAPI schema of what of() returns.
     *
     * @return array<string, mixed>
     */
    public static function schema(): array
    {
        return [
            'type' => 'object',
            'description' => 'The title resolved by the page title providers: in the path lookup the title of the URL, which a provider may take from the record of a route (e.g. a detail page).',
            'properties' => [
                'page' => ['type' => 'string', 'description' => 'The first title a page title provider returns, e.g. seo_title, else title; empty when none does.'],
                'document' => ['type' => 'string', 'description' => 'The document title (<title>): the page title joined with the website title of the site language by the site settings tca_api_headless.pageTitle.*. TypoScript title options (e.g. config.noPageTitle) are not applied.'],
            ],
            'required' => ['page', 'document'],
            'additionalProperties' => false,
        ];
    }
}
