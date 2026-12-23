<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Pages 40–44 of Fixtures/pages_meta.csv and their German translations;
 * page 41 has an og_image. Pages 50 and 52 of Fixtures/pages_twitter.csv
 * (images in sys_file_reference_twitter.csv) have Twitter and Open Graph
 * fields, 50 a German translation.
 */
final class PageMetaTest extends AbstractApiTestCase
{
    private const ALTERNATES_OF_PAGE_40 = [
        ['hreflang' => 'en-US', 'href' => 'http://localhost/meta-defaults'],
        ['hreflang' => 'de-DE', 'href' => 'http://localhost/de/meta-standard'],
        ['hreflang' => 'x-default', 'href' => 'http://localhost/meta-defaults'],
    ];

    private const NO_TWITTER_CARD = ['card' => null, 'title' => null, 'description' => null, 'images' => []];

    private const WEBSITE_EN = ['@type' => 'WebSite', 'url' => 'http://localhost/', 'inLanguage' => 'en-US'];

    private const WEBSITE_DE = ['@type' => 'WebSite', 'url' => 'http://localhost/de/', 'inLanguage' => 'de-DE'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_meta', 'pages_twitter', 'sys_file_storage', 'sys_file', 'sys_file_metadata', 'sys_file_reference', 'sys_file_reference_twitter'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        if (!is_dir($this->instancePath . '/fileadmin')) {
            mkdir($this->instancePath . '/fileadmin');
        }
        copy(__DIR__ . '/../Fixtures/Files/og-image.png', $this->instancePath . '/fileadmin/og-image.png');
    }

    #[Test]
    public function withoutCanonicalLinkTheCanonicalIsTheAbsolutePageUrlInTheRequestLanguage(): void
    {
        self::assertSame([
            'title' => ['page' => 'Meta defaults', 'document' => 'Meta defaults'],
            'robots' => 'index,follow',
            'canonical' => 'http://localhost/meta-defaults',
            'schema' => [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'url' => 'http://localhost/meta-defaults',
                'name' => 'Meta defaults',
                'inLanguage' => 'en-US',
                'isPartOf' => self::WEBSITE_EN,
                'breadcrumb' => self::breadcrumbList(['Home' => 'http://localhost/', 'Meta defaults' => 'http://localhost/meta-defaults']),
            ],
            'alternates' => self::ALTERNATES_OF_PAGE_40,
            'twitter' => self::NO_TWITTER_CARD,
        ], $this->meta('http://localhost/_api/headless_pages/40'));

        self::assertSame([
            'title' => ['page' => 'Meta Standard', 'document' => 'Meta Standard'],
            'robots' => 'index,follow',
            'canonical' => 'http://localhost/de/meta-standard',
            'schema' => [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'url' => 'http://localhost/de/meta-standard',
                'name' => 'Meta Standard',
                'inLanguage' => 'de-DE',
                'isPartOf' => self::WEBSITE_DE,
                'breadcrumb' => self::breadcrumbList(['Start' => 'http://localhost/de/', 'Meta Standard' => 'http://localhost/de/meta-standard']),
            ],
            'alternates' => self::ALTERNATES_OF_PAGE_40,
            'twitter' => self::NO_TWITTER_CARD,
        ], $this->meta('http://localhost/de/_api/headless_pages/40'));
    }

    #[Test]
    public function robotsReflectNoIndexAndNoFollow(): void
    {
        self::assertSame('noindex,nofollow', $this->meta('http://localhost/_api/headless_pages/42')['robots']);
        self::assertSame('noindex,nofollow', $this->meta('http://localhost/de/_api/headless_pages/42')['robots']);
        self::assertSame('index,nofollow', $this->meta('http://localhost/_api/headless_pages/44')['robots']);
        self::assertSame('index,nofollow', $this->meta('http://localhost/de/_api/headless_pages/44')['robots']);
    }

    #[Test]
    public function aPageThatMustNotBeIndexedHasNoCanonical(): void
    {
        $meta = $this->meta('http://localhost/_api/headless_pages/42');

        self::assertNull($meta['canonical']);
        self::assertSame('http://localhost/not-indexed', $meta['schema']['url']);
    }

    #[Test]
    public function anExplicitCanonicalLinkWins(): void
    {
        self::assertSame([
            'title' => ['page' => 'Explicit SEO title', 'document' => 'Explicit SEO title'],
            'robots' => 'index,follow',
            'canonical' => 'https://example.com/canonical',
            'schema' => [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                'url' => 'https://example.com/canonical',
                'name' => 'Explicit SEO title',
                'inLanguage' => 'en-US',
                'description' => 'Explicit description',
                'isPartOf' => self::WEBSITE_EN,
                // The breadcrumb names the page by its title, the WebPage by its SEO title.
                'breadcrumb' => self::breadcrumbList(['Home' => 'http://localhost/', 'Meta explicit' => 'http://localhost/meta-explicit']),
            ],
            // Its only version has a canonical URL of its own.
            'alternates' => [],
            'twitter' => ['card' => 'summary', 'title' => null, 'description' => null, 'images' => []],
        ], $this->meta('http://localhost/_api/headless_pages/41'));
    }

    #[Test]
    public function aCanonicalPageLinkFollowsTheRequestLanguage(): void
    {
        self::assertSame('http://localhost/about', $this->meta('http://localhost/_api/headless_pages/43')['canonical']);
        self::assertSame('http://localhost/de/ueber-uns', $this->meta('http://localhost/de/_api/headless_pages/43')['canonical']);
    }

    #[Test]
    public function aCanonicalPageLinkUnavailableInTheRequestLanguageFallsBackToThePageUrl(): void
    {
        self::assertSame('http://localhost/meta-explicit', $this->meta('http://localhost/_api/headless_pages/44')['canonical']);
        self::assertSame('http://localhost/de/nicht-gefolgt', $this->meta('http://localhost/de/_api/headless_pages/44')['canonical']);
    }

    #[Test]
    public function aCanonicalLinkThatIsNoWebUrlFallsBackToThePageUrl(): void
    {
        self::assertSame('http://localhost/record-canonical', $this->meta('http://localhost/_api/headless_pages/49')['canonical']);
    }

    #[Test]
    public function theCanonicalLinkCarriesItsTargetAndTitle(): void
    {
        self::assertNull($this->page('http://localhost/_api/headless_pages/40')['canonical_link']);
        self::assertSame(
            ['href' => 'https://example.com/canonical', 'target' => null, 'title' => 'Canonical title'],
            $this->page('http://localhost/_api/headless_pages/41')['canonical_link'],
        );
        self::assertSame(
            ['href' => 'http://localhost/about', 'target' => '_top', 'title' => null],
            $this->page('http://localhost/_api/headless_pages/43')['canonical_link'],
        );
        self::assertSame(
            ['href' => 'http://localhost/de/ueber-uns', 'target' => '_top', 'title' => null],
            $this->page('http://localhost/de/_api/headless_pages/43')['canonical_link'],
        );
        self::assertNull($this->page('http://localhost/_api/headless_pages/49')['canonical_link']);
    }

    #[Test]
    public function theOpenGraphImageHasAnAbsoluteUrl(): void
    {
        $images = $this->page('http://localhost/_api/headless_pages/41')['og_image'];

        self::assertCount(1, $images);
        self::assertMatchesRegularExpression('#^http://localhost/fileadmin/\S+\.png$#', $images[0]['publicUrl']);
        self::assertSame('Open Graph image', $images[0]['metadata']['alternative']);
        self::assertSame([40, 21], [$images[0]['width'], $images[0]['height']]);
    }

    #[Test]
    public function theTwitterCardHasTheTwitterFieldsThatAreSet(): void
    {
        $twitter = $this->meta('http://localhost/_api/headless_pages/50')['twitter'];

        self::assertSame('summary_large_image', $twitter['card']);
        self::assertSame('Twitter title', $twitter['title']);
        self::assertSame('Twitter description', $twitter['description']);
        self::assertCount(1, $twitter['images']);
        self::assertMatchesRegularExpression('#^http://localhost/fileadmin/\S+\.png$#', $twitter['images'][0]['url']);
        self::assertSame('Twitter image', $twitter['images'][0]['alt']);
    }

    #[Test]
    public function aTranslationHasItsOwnTwitterCard(): void
    {
        $twitter = $this->meta('http://localhost/de/_api/headless_pages/50')['twitter'];

        // Its own twitter_card is empty, so the tags it renders make it a summary.
        self::assertSame('summary', $twitter['card']);
        self::assertSame('Twitter-Titel', $twitter['title']);
        self::assertNull($twitter['description']);
        self::assertCount(1, $twitter['images']);
        self::assertMatchesRegularExpression('#^http://localhost/fileadmin/\S+\.png$#', $twitter['images'][0]['url']);
        self::assertSame('Twitter-Bild', $twitter['images'][0]['alt']);
    }

    #[Test]
    public function withoutTwitterCardAnyOpenGraphOrTwitterTagMakesTheCardASummary(): void
    {
        self::assertSame(self::NO_TWITTER_CARD, $this->meta('http://localhost/_api/headless_pages/40')['twitter']);
        // An og_image only.
        self::assertSame(
            ['card' => 'summary', 'title' => null, 'description' => null, 'images' => []],
            $this->meta('http://localhost/_api/headless_pages/41')['twitter'],
        );
        // An og_title only.
        self::assertSame(
            ['card' => 'summary', 'title' => null, 'description' => null, 'images' => []],
            $this->meta('http://localhost/_api/headless_pages/52')['twitter'],
        );
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function twitterPages(): array
    {
        return [
            'no social fields' => ['', 40],
            'og_image only' => ['', 41],
            'og_title only' => ['', 52],
            'Twitter fields' => ['', 50],
            'translated Twitter fields' => ['/de', 50],
        ];
    }

    #[Test]
    #[DataProvider('twitterPages')]
    public function theTwitterCardHasTheTagsTheFrontendRenders(string $language, int $uid): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript']);
        $html = (string)$this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $language . '/?id=' . $uid))->getBody();
        preg_match_all('#<meta name="(twitter:[^"]+)" content="([^"]*)"#', $html, $matches, PREG_SET_ORDER);
        $frontend = array_map(static fn (array $match): array => [$match[1], html_entity_decode($match[2])], $matches);

        $twitter = $this->meta('http://localhost' . $language . '/_api/headless_pages/' . $uid)['twitter'];
        $api = [];
        foreach (['card', 'title', 'description'] as $name) {
            if ($twitter[$name] !== null) {
                $api[] = ['twitter:' . $name, $twitter[$name]];
            }
        }
        foreach ($twitter['images'] as $image) {
            $api[] = ['twitter:image', $image['url']];
            if ($image['alt'] !== null) {
                $api[] = ['twitter:image:alt', $image['alt']];
            }
        }

        $sort = static function (array $tags): array {
            sort($tags);
            return $tags;
        };
        self::assertSame($sort($frontend), $sort($api));
    }

    #[Test]
    public function theTwitterImageHasAnAbsoluteUrl(): void
    {
        $images = $this->page('http://localhost/_api/headless_pages/50')['twitter_image'];

        self::assertCount(1, $images);
        self::assertMatchesRegularExpression('#^http://localhost/fileadmin/\S+\.png$#', $images[0]['publicUrl']);
        self::assertSame('Twitter image', $images[0]['metadata']['alternative']);
    }

    #[Test]
    public function theMetaIsTyped(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame(['$ref' => '#/components/schemas/HeadlessPagesMeta'], $schemas['HeadlessPagesRead']['properties']['meta']);
        self::assertSame(['title', 'robots', 'canonical', 'schema', 'alternates', 'twitter'], $schemas['HeadlessPagesMeta']['required']);
        self::assertSame(
            ['@context', '@type', 'url', 'name', 'inLanguage', 'description', 'isPartOf', 'breadcrumb'],
            array_keys($schemas['HeadlessPagesMeta']['properties']['schema']['properties']),
        );
        self::assertSame(['@type', 'url', 'inLanguage'], $schemas['HeadlessPagesMeta']['properties']['schema']['properties']['isPartOf']['required']);
        self::assertSame(
            ['@type', 'position', 'name', 'item'],
            $schemas['HeadlessPagesMeta']['properties']['schema']['properties']['breadcrumb']['properties']['itemListElement']['items']['required'],
        );
        self::assertSame(['card', 'title', 'description', 'images'], $schemas['HeadlessPagesMeta']['properties']['twitter']['required']);
        self::assertSame(['url', 'alt'], $schemas['HeadlessPagesMeta']['properties']['twitter']['properties']['images']['items']['required']);
        self::assertSame(['$ref' => '#/components/schemas/FileObject'], $schemas['HeadlessPagesRead']['properties']['og_image']['items']);
        self::assertSame(['$ref' => '#/components/schemas/FileObject'], $schemas['HeadlessPagesRead']['properties']['twitter_image']['items']);
        foreach (['twitter_title', 'twitter_description', 'twitter_card'] as $column) {
            self::assertArrayHasKey($column, $schemas['HeadlessPagesRead']['properties']);
        }
    }

    #[Test]
    public function aSiteWithoutTheSetHasNoMetaSchema(): void
    {
        self::assertArrayNotHasKey('HeadlessPagesMeta', $this->openApiDocument('other')['components']['schemas']);
    }

    /**
     * @param array<string, string> $urls URL by name, from the site root down
     * @return array<string, mixed>
     */
    private static function breadcrumbList(array $urls): array
    {
        $items = [];
        foreach ($urls as $name => $url) {
            $items[] = ['@type' => 'ListItem', 'position' => \count($items) + 1, 'name' => $name, 'item' => $url];
        }

        return ['@type' => 'BreadcrumbList', 'itemListElement' => $items];
    }

    /**
     * @return array<string, mixed>
     */
    private function meta(string $url): array
    {
        return $this->page($url)['meta'];
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $url): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());

        return $this->json($response);
    }
}
