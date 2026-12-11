<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Pages 800–806 of Fixtures/pages_languages.csv on the site "main": English,
 * German (strict), French (free, no fallbacks), Spanish (free, falling back
 * to English) and Italian (fallback to English).
 */
final class LanguageVersionsTest extends AbstractApiTestCase
{
    private const LANGUAGES = ['' => 0, 'de/' => 1, 'fr/' => 2, 'es/' => 3, 'it/' => 4];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_languages.csv');
        // The frontend answers a page it doesn't serve with the error page of the site.
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_error.csv');
    }

    #[Test]
    public function aTranslatedPageListsItsVersionInEveryLanguage(): void
    {
        self::assertSame([
            ['languageId' => 0, 'locale' => 'en-US', 'hreflang' => 'en-US', 'title' => 'English', 'url' => 'http://localhost/translated', 'available' => true, 'active' => false],
            ['languageId' => 1, 'locale' => 'de-DE', 'hreflang' => 'de-DE', 'title' => 'German', 'url' => 'http://localhost/de/uebersetzt', 'available' => true, 'active' => true],
            ['languageId' => 2, 'locale' => 'fr-FR', 'hreflang' => 'fr-FR', 'title' => 'French', 'url' => 'http://localhost/fr/traduit', 'available' => true, 'active' => false],
            ['languageId' => 3, 'locale' => 'es-ES', 'hreflang' => 'es-ES', 'title' => 'Spanish', 'url' => 'http://localhost/es/translated', 'available' => true, 'active' => false],
            ['languageId' => 4, 'locale' => 'it-IT', 'hreflang' => 'it-IT', 'title' => 'Italian', 'url' => 'http://localhost/it/tradotto', 'available' => true, 'active' => false],
        ], $this->page('de/', 800)['languages']);
    }

    #[Test]
    public function anUntranslatedPageIsAvailableWhereTheLanguageFallsBackToTheDefaultLanguage(): void
    {
        $languages = $this->page('', 801)['languages'];

        self::assertSame(
            [0 => true, 1 => false, 2 => false, 3 => true, 4 => true],
            array_column($languages, 'available', 'languageId'),
        );
        self::assertSame(
            [0 => 'http://localhost/untranslated', 1 => null, 2 => null, 3 => 'http://localhost/es/untranslated', 4 => 'http://localhost/it/untranslated'],
            array_column($languages, 'url', 'languageId'),
        );
        self::assertSame([0 => true, 1 => false, 2 => false, 3 => false, 4 => false], array_column($languages, 'active', 'languageId'));
    }

    #[Test]
    public function translationSettingsOfThePageLimitTheVersions(): void
    {
        // Hidden if not translated: no fallback in any language.
        self::assertSame(
            [0 => true, 1 => true, 2 => false, 3 => false, 4 => false],
            array_column($this->page('', 804)['languages'], 'available', 'languageId'),
        );
        // Hidden in the default language.
        self::assertSame(
            [0 => false, 1 => true, 2 => false, 3 => false, 4 => false],
            array_column($this->page('de/', 805)['languages'], 'available', 'languageId'),
        );
        // A hidden translation is none.
        self::assertSame(
            [0 => true, 1 => false, 2 => true, 3 => true, 4 => true],
            array_column($this->page('fr/', 806)['languages'], 'available', 'languageId'),
        );
    }

    /**
     * @return \Generator<string, array{int}>
     */
    public static function pages(): \Generator
    {
        foreach ([800, 801, 802, 803, 804, 805, 806] as $uid) {
            yield 'page ' . $uid => [$uid];
        }
    }

    #[Test]
    #[DataProvider('pages')]
    public function aVersionIsAvailableWhereTheFrontendServesThePage(int $uid): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript']);
        // Page 805 is hidden in the default language.
        $languages = $this->page($uid === 805 ? 'de/' : '', $uid)['languages'];
        foreach (self::LANGUAGES as $base => $languageId) {
            self::assertSame(
                $languages[$languageId]['available'] ? 200 : 404,
                $this->request('http://localhost/' . $base . '?id=' . $uid)->getStatusCode(),
                'Language ' . $languageId,
            );
        }
    }

    #[Test]
    public function alternatesListTranslatedVersionsWithXDefault(): void
    {
        $expected = [
            ['hreflang' => 'en-US', 'href' => 'http://localhost/translated'],
            ['hreflang' => 'de-DE', 'href' => 'http://localhost/de/uebersetzt'],
            ['hreflang' => 'fr-FR', 'href' => 'http://localhost/fr/traduit'],
            ['hreflang' => 'it-IT', 'href' => 'http://localhost/it/tradotto'],
            ['hreflang' => 'x-default', 'href' => 'http://localhost/translated'],
        ];
        // The same in every language, fallbacks included.
        foreach (array_keys(self::LANGUAGES) as $base) {
            self::assertSame($expected, $this->page($base, 800)['meta']['alternates'], 'Language ' . $base);
        }
    }

    #[Test]
    public function alternatesLeaveOutPagesWithoutIndexAndVersionsWithTheirOwnCanonicalUrl(): void
    {
        self::assertSame([], $this->page('', 801)['meta']['alternates'], 'A single alternate is none.');
        self::assertSame([], $this->page('', 802)['meta']['alternates']);
        self::assertSame([], $this->page('de/', 802)['meta']['alternates']);
        self::assertSame([
            ['hreflang' => 'en-US', 'href' => 'http://localhost/own-canonical'],
            ['hreflang' => 'fr-FR', 'href' => 'http://localhost/fr/canonique-propre'],
            ['hreflang' => 'x-default', 'href' => 'http://localhost/own-canonical'],
        ], $this->page('', 803)['meta']['alternates']);
        self::assertSame([], $this->page('de/', 805)['meta']['alternates']);
    }

    /**
     * @return \Generator<string, array{string, int}>
     */
    public static function servedPages(): \Generator
    {
        $pages = [
            '' => [800, 801, 802, 803, 804, 806],
            'de/' => [800, 802, 803, 804, 805],
            'fr/' => [800, 803, 806],
            'es/' => [800, 801, 803],
            'it/' => [800, 801, 806],
        ];
        foreach ($pages as $base => $uids) {
            foreach ($uids as $uid) {
                yield '/' . $base . ' page ' . $uid => [$base, $uid];
            }
        }
    }

    #[Test]
    #[DataProvider('servedPages')]
    public function alternatesMatchTheHreflangTagsOfTheFrontend(string $base, int $uid): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript']);
        $page = $this->page($base, $uid);
        $response = $this->request($page['languages'][self::LANGUAGES[$base]]['url']);
        self::assertSame(200, $response->getStatusCode());

        preg_match_all('#<link rel="alternate" hreflang="([^"]+)" href="([^"]+)"#', (string)$response->getBody(), $tags, PREG_SET_ORDER);
        self::assertSame(
            array_map(static fn (array $tag): array => ['hreflang' => $tag[1], 'href' => html_entity_decode($tag[2])], $tags),
            $page['meta']['alternates'],
        );
    }

    #[Test]
    public function languageVersionsAndAlternatesAreTyped(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame(
            ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/HeadlessPagesLanguage']],
            array_diff_key($schemas['HeadlessPagesRead']['properties']['languages'], ['description' => true]),
        );
        self::assertContains('languages', $schemas['HeadlessPagesRead']['required']);
        self::assertSame(['languageId', 'locale', 'hreflang', 'title', 'url', 'available', 'active'], $schemas['HeadlessPagesLanguage']['required']);
        self::assertFalse($schemas['HeadlessPagesLanguage']['additionalProperties']);
        self::assertContains('alternates', $schemas['HeadlessPagesMeta']['required']);
        self::assertSame(['hreflang', 'href'], $schemas['HeadlessPagesMeta']['properties']['alternates']['items']['required']);
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $base, int $uid): array
    {
        $response = $this->request('http://localhost/' . $base . '_api/headless_pages/' . $uid);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response);
    }
}
