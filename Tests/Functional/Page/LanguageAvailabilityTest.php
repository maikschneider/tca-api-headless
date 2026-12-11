<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The API delivers pages 800–806 of Fixtures/pages_languages.csv in a
 * language exactly where the frontend of the site "main" serves them: German
 * (strict), French (free, no fallbacks), Spanish (free, falling back to
 * English) and Italian (fallback to English), with the translation settings
 * of the pages.
 */
final class LanguageAvailabilityTest extends AbstractApiTestCase
{
    private const PAGES = [800, 801, 802, 803, 804, 805, 806];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_languages.csv');
        // The frontend answers a page it doesn't serve with the error page of the site.
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_error.csv');
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript']);
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function languageBases(): \Generator
    {
        foreach (['', 'de/', 'fr/', 'es/', 'it/'] as $base) {
            yield '/' . $base => [$base];
        }
    }

    #[Test]
    #[DataProvider('languageBases')]
    public function aPageIsShownWhereTheFrontendServesIt(string $base): void
    {
        foreach (self::PAGES as $uid) {
            $served = $this->request('http://localhost/' . $base . '?id=' . $uid)->getStatusCode();
            $response = $this->request('http://localhost/' . $base . '_api/headless_pages/' . $uid);

            self::assertSame($served, $response->getStatusCode(), 'Page ' . $uid);
            self::assertSame($served, $this->request('http://localhost/' . $base . '_api/headless_navigation/' . $uid)->getStatusCode(), 'Navigation ' . $uid);
            if ($served === 200) {
                $breadcrumbs = $this->json($response)['breadcrumbs'];
                self::assertSame($uid, end($breadcrumbs)['uid'], 'Page ' . $uid);
            }
        }
    }

    #[Test]
    #[DataProvider('languageBases')]
    public function aPathFindsAPageWhereTheFrontendServesIt(string $base): void
    {
        // Every slug of the pages and their translations, in every language.
        $slugs = [
            '/translated' => 800, '/untranslated' => 801, '/hidden-from-search' => 802, '/own-canonical' => 803,
            '/translated-only' => 804, '/no-default' => 805, '/hidden-translation' => 806,
            '/uebersetzt' => 800, '/traduit' => 800, '/tradotto' => 800, '/vor-suche-verborgen' => 802,
            '/eigene-kanonische' => 803, '/canonique-propre' => 803, '/nur-uebersetzt' => 804,
            '/ohne-standard' => 805, '/verborgene-uebersetzung' => 806, '/traduction-visible' => 806,
        ];
        foreach ($slugs as $slug => $uid) {
            $served = $this->request('http://localhost/' . $base . ltrim($slug, '/'))->getStatusCode() === 200;
            $collection = $this->json($this->request('http://localhost/' . $base . '_api/headless_pages?path=' . $slug));

            self::assertSame($served ? [$uid] : [], array_column($collection['hydra:member'], 'uid'), $slug);
        }
    }

    #[Test]
    #[DataProvider('languageBases')]
    public function theNavigationListsAPageWhereTheFrontendServesIt(string $base): void
    {
        // The site root is untranslated in French, which has no fallback.
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', ['uid' => 870, 'pid' => 0, 'title' => 'Accueil', 'slug' => '/', 'doktype' => 1, 'is_siteroot' => 1, 'sys_language_uid' => 2, 'l10n_parent' => 1]);
        $served = array_values(array_filter(
            self::PAGES,
            fn (int $uid): bool => $this->request('http://localhost/' . $base . '?id=' . $uid)->getStatusCode() === 200,
        ));
        $children = $this->json($this->request('http://localhost/' . $base . '_api/headless_navigation/1?depth=1'))['children'];

        self::assertSame($served, array_values(array_intersect(array_column($children, 'uid'), self::PAGES)));
    }
}
