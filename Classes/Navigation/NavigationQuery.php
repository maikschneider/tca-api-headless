<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Navigation;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;

/**
 * The query parameters of a navigation request: the number of page levels
 * below the requested page (the depth capped at the site's maximum, or the
 * site's default without it) and the page the visitor is on.
 *
 * @internal
 */
final class NavigationQuery
{
    public const DEPTH = 'depth';

    public const CURRENT = 'current';

    /**
     * The first parameter given that is not a positive integer.
     */
    public static function invalidParameter(ServerRequestInterface $request): ?string
    {
        foreach ([self::DEPTH, self::CURRENT] as $name) {
            if (\array_key_exists($name, $request->getQueryParams()) && self::positiveInteger($request, $name) === null) {
                return $name;
            }
        }

        return null;
    }

    public static function depth(ServerRequestInterface $request, Site $site): int
    {
        $settings = $site->getSettings();
        $requested = self::positiveInteger($request, self::DEPTH);
        if ($requested === null) {
            return (int)$settings->get('tca_api_headless.navigation.depth', 2);
        }

        return min($requested, (int)$settings->get('tca_api_headless.navigation.maxDepth', 5));
    }

    public static function spacers(Site $site): bool
    {
        return (bool)$site->getSettings()->get('tca_api_headless.navigation.spacers', false);
    }

    public static function currentPage(ServerRequestInterface $request): ?int
    {
        return self::positiveInteger($request, self::CURRENT);
    }

    private static function positiveInteger(ServerRequestInterface $request, string $name): ?int
    {
        $value = $request->getQueryParams()[$name] ?? null;
        if (!\is_string($value) || preg_match('/^\d+\z/', $value) !== 1 || (int)$value < 1) {
            return null;
        }

        return (int)$value;
    }
}
