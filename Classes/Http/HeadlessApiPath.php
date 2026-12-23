<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Http;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * @internal
 */
final class HeadlessApiPath
{
    /**
     * The API prefix of the site or of the request language the request path
     * is below, like TCA API matches its requests; null outside the API or on
     * a site without the headless add-on.
     */
    public static function prefix(ServerRequestInterface $request): ?string
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return null;
        }
        $settings = $site->getSettings();
        if (!$settings->get('tca_api_headless.enabled', false) || !$settings->get('tca_api.enabled', true) || !$settings->has('tca_api.apiPrefix')) {
            return null;
        }

        $prefix = rtrim('/' . ltrim((string)$settings->get('tca_api.apiPrefix'), '/'), '/');
        $language = $request->getAttribute('language');
        $languagePath = $language instanceof SiteLanguage ? rtrim($language->getBase()->getPath(), '/') : '';
        $path = $request->getUri()->getPath();
        foreach ([$languagePath . $prefix, $prefix] as $candidate) {
            if ($path === $candidate || str_starts_with($path, $candidate . '/')) {
                return $candidate;
            }
        }

        return null;
    }
}
