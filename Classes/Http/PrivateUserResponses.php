<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Marks every API response of a headless site to a logged-in frontend user
 * as private: it may hold what only the user's groups see, and a shared
 * cache keys by URL, not by session.
 *
 * @internal
 */
final readonly class PrivateUserResponses implements MiddlewareInterface
{
    public function __construct(
        private Context $context,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        if (!$this->context->getPropertyFromAspect('frontend.user', 'isLoggedIn', false) || !$this->isHeadlessApiRequest($request)) {
            return $response;
        }
        if (in_array('no-store', array_map(trim(...), explode(',', strtolower($response->getHeaderLine('Cache-Control')))), true)) {
            return $response;
        }

        return $response->withHeader('Cache-Control', 'private, no-store');
    }

    /**
     * Below the API prefix of the site or of the request language, like
     * TCA API matches its requests.
     */
    private function isHeadlessApiRequest(ServerRequestInterface $request): bool
    {
        $site = $request->getAttribute('site');
        if (!$site instanceof Site) {
            return false;
        }
        $settings = $site->getSettings();
        if (!$settings->get('tca_api_headless.enabled', false) || !$settings->has('tca_api.apiPrefix')) {
            return false;
        }

        $prefix = rtrim('/' . ltrim((string)$settings->get('tca_api.apiPrefix'), '/'), '/');
        $language = $request->getAttribute('language');
        $languagePath = $language instanceof SiteLanguage ? rtrim($language->getBase()->getPath(), '/') : '';
        $path = $request->getUri()->getPath();
        foreach ([$prefix, $languagePath . $prefix] as $candidate) {
            if ($path === $candidate || str_starts_with($path, $candidate . '/')) {
                return true;
            }
        }

        return false;
    }
}
