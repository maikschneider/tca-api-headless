<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Navigation;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\CreatesLinkPages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Compares the targets of the navigation below page 1500 (shortcuts of
 * Fixtures/pages_shortcuts.csv and the link pages of CreatesLinkPages) with
 * the links of a frontend menu of the same pages (Fixtures/TypoScript/menu.typoscript).
 */
final class NavigationTargetParityTest extends AbstractApiTestCase
{
    use CreatesLinkPages;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_shortcuts.csv');
        $this->createLinkPages();
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/menu.typoscript']);
    }

    /**
     * Entries the frontend menu links although nothing is delivered there,
     * or links to a page that redirects on: the API's target instead.
     */
    private const DIVERGING = [
        // Below a hidden page that extends to subpages: the frontend answers 404.
        'Below hidden' => null,
        // Shortcuts and links leading to each other: the frontend links the page itself, which fails.
        'Loop A' => null,
        'Loop B' => null,
        'To a looping link' => null,
        // TYPO3 14 links the link page the shortcut leads to, which redirects there.
        'To external link' => 'https://typo3.org/',
        // TYPO3 13 links a shortcut to a random subpage itself, which redirects to one.
        'To random subpage' => 'http://localhost/shortcuts/to-random-subpage/only-subpage',
    ];

    /**
     * Link pages and shortcuts the frontend doesn't redirect from although menus link them.
     */
    private const NOT_REDIRECTED = [
        // The page of another site renders without its TypoScript in this test.
        'To other site' => true,
        // TYPO3 14 has no redirect to an email address.
        'Mail' => true,
        // TYPO3 13 redirects a link page without its required URL to the site root.
        'Without link' => true,
    ];

    /**
     * @return array<string, array{string}>
     */
    public static function languages(): array
    {
        return ['English' => [''], 'German' => ['/de']];
    }

    #[Test]
    #[DataProvider('languages')]
    public function targetsAreWhereTheFrontendMenuLinks(string $language): void
    {
        $menu = $this->frontendMenu('http://localhost' . $language . '/?id=1500');
        $navigation = $this->json($this->request('http://localhost' . $language . '/_api/headless_navigation/1500?depth=1'));

        self::assertNotEmpty($navigation['children']);
        foreach ($navigation['children'] as $entry) {
            $title = $entry['title'];
            $link = \array_key_exists('target', $entry) ? $entry['target']['url'] ?? null : $entry['url'];
            // Left out or not linked by the frontend: the API has no target.
            $expected = \array_key_exists($title, self::DIVERGING) ? self::DIVERGING[$title] : $menu[$title] ?? null;

            self::assertSame($expected, $link, $title);
        }
        self::assertSame([], array_diff_key($menu, array_column($navigation['children'], 'url', 'title')), 'Linked only in the frontend menu');
    }

    /**
     * Where the frontend redirects from a link page or shortcut, the target is
     * the URL it ends on; where it answers with an error, there is no target.
     */
    #[Test]
    #[DataProvider('languages')]
    public function targetsAreWhereTheFrontendRedirects(string $language): void
    {
        $navigation = $this->json($this->request('http://localhost' . $language . '/_api/headless_navigation/1500?depth=1'));

        foreach ($navigation['children'] as $entry) {
            if (!\array_key_exists('target', $entry) || isset(self::NOT_REDIRECTED[$entry['title']])) {
                continue;
            }
            [$redirected, $url] = $this->frontendRedirect($entry['url']);
            if ($url === null) {
                self::assertNull($entry['target'], $entry['title']);
            } elseif ($redirected) {
                self::assertSame($url, $entry['target']['url'] ?? null, $entry['title']);
            }
        }
    }

    /**
     * Like the frontend, a chain of shortcuts ends after 20 hops: with 20
     * shortcuts after the first one it leads to its target, with 21 nowhere.
     */
    #[Test]
    public function aChainEndsWhereTheFrontendStopsFollowingIt(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('pages');
        $connection->insert('pages', ['uid' => 1600, 'pid' => 1500, 'title' => 'Chains', 'slug' => '/chains', 'doktype' => 254]);
        foreach ([1610 => 20, 1640 => 21] as $first => $following) {
            for ($uid = $first; $uid <= $first + $following; $uid++) {
                $connection->insert('pages', [
                    'uid' => $uid, 'pid' => 1600, 'title' => 'Chain ' . $uid, 'slug' => '/chains/' . $uid,
                    'doktype' => 4, 'shortcut' => $uid < $first + $following ? $uid + 1 : 1510,
                ]);
            }
        }

        foreach ([1610 => 'http://localhost/shortcuts/target', 1640 => null] as $first => $url) {
            self::assertSame($url, $this->frontendRedirect('http://localhost/chains/' . $first)[1], 'frontend ' . $first);
            self::assertSame($url, $this->json($this->request('http://localhost/_api/headless_pages/' . $first))['target']['url'] ?? null, 'API ' . $first);
        }
    }

    /**
     * Follows the redirects of the frontend on this host.
     *
     * @return array{bool, ?string} whether it redirected, and the URL it ends on, null for an error
     */
    private function frontendRedirect(string $url): array
    {
        $redirected = false;
        for ($hop = 0; $hop < 5; $hop++) {
            try {
                $response = $this->request($url);
            } catch (\RuntimeException) {
                // TYPO3 13 fails with an exception on shortcuts leading to each other.
                return [$redirected, null];
            }
            $location = $response->getHeaderLine('Location');
            if ($response->getStatusCode() >= 400 || ($response->getStatusCode() >= 300 && $location === '')) {
                return [$redirected, null];
            }
            if ($response->getStatusCode() < 300) {
                return [$redirected, $url];
            }
            $redirected = true;
            $url = $location;
            if (!str_starts_with($url, 'http://localhost/')) {
                break;
            }
        }

        return [$redirected, $url];
    }

    /**
     * The menu items of a frontend page: the URL they link to by title, null when not linked.
     *
     * @return array<string, ?string>
     */
    private function frontendMenu(string $url): array
    {
        $html = (string)$this->request($url)->getBody();
        preg_match_all('#<li>(?:<a href="([^"]*)"[^>]*>)?([^<]*)#', $html, $matches, PREG_SET_ORDER);
        $menu = [];
        foreach ($matches as $match) {
            $menu[html_entity_decode($match[2])] = $match[1] !== '' ? html_entity_decode($match[1]) : null;
        }

        return $menu;
    }
}
