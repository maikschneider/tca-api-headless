<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Api;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class EnabledSiteTest extends AbstractApiTestCase
{
    #[Test]
    public function aPageOfTheSiteIsServed(): void
    {
        $response = $this->request('http://localhost/_api/headless_pages/2');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('application/ld+json', $response->getHeaderLine('Content-Type'));
        self::assertSame([
            '@type' => 'HeadlessPages',
            '@id' => '/_api/headless_pages/2',
            'uid' => 2,
            'title' => 'About',
            'nav_title' => 'About us',
            'subtitle' => '',
            'abstract' => null,
            'lastUpdated' => null,
            'layout' => 0,
            'backend_layout' => 'default',
            'media' => [],
            'slug' => '/about',
            'seo_title' => '',
            'description' => null,
            'no_index' => 0,
            'no_follow' => 0,
            'canonical_link' => null,
            'og_title' => '',
            'og_description' => null,
            'og_image' => [],
            'twitter_title' => '',
            'twitter_description' => null,
            'twitter_image' => [],
            'twitter_card' => '',
            'categories' => [],
            'breadcrumbs' => [
                ['uid' => 1, 'title' => 'Home', 'nav_title' => '', 'url' => 'http://localhost/', 'doktype' => 1],
                ['uid' => 2, 'title' => 'About', 'nav_title' => 'About us', 'url' => 'http://localhost/about', 'doktype' => 1],
            ],
            'languages' => [
                ['languageId' => 0, 'locale' => 'en-US', 'hreflang' => 'en-US', 'title' => 'English', 'url' => 'http://localhost/about', 'available' => true, 'active' => true],
                ['languageId' => 1, 'locale' => 'de-DE', 'hreflang' => 'de-DE', 'title' => 'German', 'url' => 'http://localhost/de/ueber-uns', 'available' => true, 'active' => false],
                ['languageId' => 2, 'locale' => 'fr-FR', 'hreflang' => 'fr-FR', 'title' => 'French', 'url' => null, 'available' => false, 'active' => false],
                ['languageId' => 3, 'locale' => 'es-ES', 'hreflang' => 'es-ES', 'title' => 'Spanish', 'url' => 'http://localhost/es/about', 'available' => true, 'active' => false],
                ['languageId' => 4, 'locale' => 'it-IT', 'hreflang' => 'it-IT', 'title' => 'Italian', 'url' => 'http://localhost/it/about', 'available' => true, 'active' => false],
            ],
            'meta' => [
                'title' => ['page' => 'About', 'document' => 'About'],
                'robots' => 'index,follow',
                'canonical' => 'http://localhost/about',
                'schema' => [
                    '@context' => 'https://schema.org',
                    '@type' => 'WebPage',
                    'url' => 'http://localhost/about',
                    'name' => 'About',
                    'inLanguage' => 'en-US',
                    'isPartOf' => ['@type' => 'WebSite', 'url' => 'http://localhost/', 'inLanguage' => 'en-US'],
                    'breadcrumb' => [
                        '@type' => 'BreadcrumbList',
                        'itemListElement' => [
                            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'http://localhost/'],
                            ['@type' => 'ListItem', 'position' => 2, 'name' => 'About us', 'item' => 'http://localhost/about'],
                        ],
                    ],
                ],
                'alternates' => [
                    ['hreflang' => 'en-US', 'href' => 'http://localhost/about'],
                    ['hreflang' => 'de-DE', 'href' => 'http://localhost/de/ueber-uns'],
                    ['hreflang' => 'x-default', 'href' => 'http://localhost/about'],
                ],
                'twitter' => ['card' => null, 'title' => null, 'description' => null, 'images' => []],
            ],
            'regions' => [],
        ], $this->json($response));
    }

    #[Test]
    public function theSiteRootIsServed(): void
    {
        $response = $this->request('http://localhost/_api/headless_pages/1');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('Home', $this->json($response)['title']);
    }

    #[Test]
    public function aNavigationRootOfTheSiteIsServed(): void
    {
        $response = $this->request('http://localhost/_api/headless_navigation/2');

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([
            '@type' => 'HeadlessNavigation',
            '@id' => '/_api/headless_navigation/2',
            'uid' => 2,
            'title' => 'About',
            'nav_title' => 'About us',
            'slug' => '/about',
            'doktype' => 1,
            'url' => 'http://localhost/about',
            'current' => false,
            'active' => false,
            'hasSubpages' => false,
            'children' => [],
        ], $this->json($response));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pageResources(): array
    {
        return [
            'pages' => ['headless_pages'],
            'navigation' => ['headless_navigation'],
        ];
    }

    #[Test]
    #[DataProvider('pageResources')]
    public function aPageOfAnotherSiteAnswersLikeAMissingPage(string $resource): void
    {
        $missing = $this->request('http://localhost/_api/' . $resource . '/999');
        self::assertSame(404, $missing->getStatusCode());

        foreach ([10, 11] as $uid) {
            $response = $this->request('http://localhost/_api/' . $resource . '/' . $uid);
            self::assertSame(404, $response->getStatusCode(), 'uid ' . $uid);
            self::assertSame((string)$missing->getBody(), (string)$response->getBody(), 'uid ' . $uid);
        }
    }

    #[Test]
    #[DataProvider('pageResources')]
    public function aSysfolderIsNotServed(string $resource): void
    {
        self::assertSame(404, $this->request('http://localhost/_api/' . $resource . '/3')->getStatusCode());
    }

    #[Test]
    public function theNavigationCannotBeListed(): void
    {
        self::assertSame(405, $this->request('http://localhost/_api/headless_navigation?path=/')->getStatusCode());
    }

    #[Test]
    public function contentHasNoEndpointOfItsOwn(): void
    {
        self::assertSame(405, $this->request('http://localhost/_api/headless_content')->getStatusCode());
        self::assertSame(405, $this->request('http://localhost/_api/headless_content/1')->getStatusCode());
    }

    #[Test]
    public function responsesAreNotCached(): void
    {
        foreach (['headless_pages/1', 'headless_navigation/1'] as $path) {
            $response = $this->request('http://localhost/_api/' . $path);
            self::assertSame(200, $response->getStatusCode(), $path);
            self::assertFalse($response->hasHeader('X-TCA-API-Cache'), $path);
        }

        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('cache_tca_api')->count('*', 'cache_tca_api', []));
    }

    #[Test]
    public function theResourcesAreDocumented(): void
    {
        $document = $this->openApiDocument('main');

        self::assertArrayHasKey('/_api/headless_pages/{uid}', $document['paths']);
        self::assertArrayHasKey('/_api/headless_navigation/{uid}', $document['paths']);
        self::assertArrayHasKey('HeadlessContentRead', $document['components']['schemas']);
    }
}
