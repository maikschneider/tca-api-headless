<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\OperationHandler;

use MaikSchneider\TcaApi\Configuration\ApiDefinition;
use MaikSchneider\TcaApi\Dispatcher\RequestContext;
use MaikSchneider\TcaApi\Enum\AccessRole;
use MaikSchneider\TcaApi\OperationHandler\OperationHandlerInterface;
use MaikSchneider\TcaApi\Registry\ApiRegistry;
use MaikSchneider\TcaApi\Serializer\HydraResponseBuilder;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\EventListener\BuildNavigationTree;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;

/**
 * What a frontend loads once at its start, in the request language: the site,
 * its languages, the navigations the site names in the setting
 * tca_api_headless.bootstrap.navigations ("name:uid", each read like a
 * headless_navigation show response without a current page) and the site
 * settings listed in tca_api_headless.bootstrap.settings.
 *
 * Nothing in it depends on a visitor beyond what the navigation shows to the
 * visitor's frontend groups; the session stays with headless_session. A cached
 * response expires with the pages of its navigations; like the frontend's page
 * cache, it needs a cache flush after a change of the site configuration.
 *
 * @internal
 */
final readonly class HeadlessBootstrapHandler implements OperationHandlerInterface
{
    public const RESOURCE = 'headless_bootstrap';

    public const NAVIGATIONS_SETTING = 'tca_api_headless.bootstrap.navigations';

    public const SETTINGS_SETTING = 'tca_api_headless.bootstrap.settings';

    public function __construct(
        private HeadlessPageHandler $pageHandler,
        private ApiRegistry $apiRegistry,
        private FrontendBase $frontendBase,
        private HydraResponseBuilder $hydraResponseBuilder,
        private CacheDependencies $cacheDependencies,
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
        if (!$site instanceof Site || !$language instanceof SiteLanguage) {
            return $this->hydraResponseBuilder->buildError(404, 'Resource not found', 'Not Found');
        }
        // A site base without host is served on any host, and URLs complete with the one of the request.
        if ($site->getBase()->getHost() === '') {
            $this->cacheDependencies->skip();
        }
        $settings = $site->getSettings();

        return $this->hydraResponseBuilder->buildItem([
            'site' => [
                'identifier' => $site->getIdentifier(),
                'rootPageId' => $site->getRootPageId(),
                'websiteTitle' => self::websiteTitle($site, $language),
                'frontendBase' => $this->frontendBase->siteBase($site, $request),
            ],
            'languages' => array_values(array_map(fn (SiteLanguage $siteLanguage): array => [
                'languageId' => $siteLanguage->getLanguageId(),
                'locale' => $siteLanguage->getLocale()->getName(),
                'hreflang' => $siteLanguage->getHreflang(),
                'title' => $siteLanguage->getTitle(),
                'navigationTitle' => $siteLanguage->getNavigationTitle(),
                'base' => $this->frontendBase->languageBase($site, $siteLanguage, $request),
                'fallbacks' => array_values(array_map(intval(...), $siteLanguage->getFallbackLanguageIds())),
            ], $site->getLanguages())),
            'navigations' => (object)$this->navigations($request, $settings),
            'settings' => (object)self::listedSettings($settings),
        ]);
    }

    /**
     * @return array<string, mixed> the value of each listed setting, null when not set
     */
    private static function listedSettings(SiteSettings $settings): array
    {
        $values = [];
        foreach (self::settingKeys($settings) as $key) {
            $values[$key] = $settings->get($key);
        }

        return $values;
    }

    /**
     * The navigations a site names: the uid of the page each starts from, by name.
     *
     * @return array<string, int>
     * @throws \InvalidArgumentException when an entry is no "name:uid" or a name is used twice
     */
    public static function navigationPages(SiteSettings $settings): array
    {
        $pages = [];
        foreach ((array)$settings->get(self::NAVIGATIONS_SETTING, []) as $entry) {
            if (!\is_string($entry) || preg_match('/^([A-Za-z0-9_-]+):([1-9]\d{0,9})\z/', trim($entry), $match) !== 1 || isset($pages[$match[1]])) {
                throw new \InvalidArgumentException(\sprintf('The site setting %s needs unique entries "name:uid" (name of letters, digits, "-" and "_"), not "%s".', self::NAVIGATIONS_SETTING, \is_scalar($entry) ? $entry : get_debug_type($entry)), 1797300001);
            }
            $pages[$match[1]] = (int)$match[2];
        }

        return $pages;
    }

    /**
     * The site settings a site lists for the frontend.
     *
     * @return list<string>
     */
    public static function settingKeys(SiteSettings $settings): array
    {
        $keys = array_map(static fn (mixed $key): string => trim((string)$key), (array)$settings->get(self::SETTINGS_SETTING, []));

        return array_values(array_unique(array_filter($keys, static fn (string $key): bool => $key !== '')));
    }

    /**
     * Whether the site serves the navigation to anyone: only then is it part of
     * a response that is the same for everyone.
     */
    public static function servesNavigation(?ApiDefinition $navigation, RequestContext $context): bool
    {
        return $navigation !== null
            && $context->isDefinitionEnabled($navigation)
            && $context->isResourceAllowed($navigation->resourceName)
            && $navigation->readRole('show') === AccessRole::PUBLIC;
    }

    /**
     * Each navigation the site names, as headless_navigation shows it without a
     * current page, or null where it doesn't deliver the page.
     *
     * @return array<string, \stdClass|null>
     */
    private function navigations(ServerRequestInterface $request, SiteSettings $settings): array
    {
        $navigation = $this->apiRegistry->get(BuildNavigationTree::RESOURCE);
        $served = self::servesNavigation($navigation, new RequestContext($settings, $request));
        $navigations = [];
        foreach (self::navigationPages($settings) as $name => $pageUid) {
            $navigations[$name] = $served && $navigation !== null ? $this->navigation($pageUid, $request, $navigation) : null;
        }

        return $navigations;
    }

    private function navigation(int $pageUid, ServerRequestInterface $request, ApiDefinition $navigation): ?\stdClass
    {
        $response = $this->pageHandler->handle(
            $request->withQueryParams([])
                ->withAttribute('tca_api.uid', $pageUid)
                ->withAttribute('tca_api.operation', 'show')
                ->withAttribute('tca_api.fields', []),
            $navigation,
        );
        if ($response->getStatusCode() !== 200) {
            return null;
        }
        // Decoded as objects, so empty JSON objects stay objects.
        $data = json_decode((string)$response->getBody(), false, 512, JSON_THROW_ON_ERROR);

        return $data instanceof \stdClass ? $data : null;
    }

    /**
     * The website title of the language, or else of the site, like the
     * frontend's title tag; null without one.
     */
    private static function websiteTitle(Site $site, SiteLanguage $language): ?string
    {
        $title = trim($language->getWebsiteTitle());
        if ($title === '') {
            $title = trim((string)($site->getConfiguration()['websiteTitle'] ?? ''));
        }

        return $title !== '' ? $title : null;
    }
}
