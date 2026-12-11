<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * With EXT:redirects, the path lookup answers with the redirect of
 * Fixtures/sys_redirect.csv the frontend would send for the path.
 */
final class PathRedirectTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'redirects', 'form', 'felogin'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_shortcuts', 'sys_redirect', 'pages_error', 'tt_content_error'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function aRedirectedPathAnswersWithTheRedirectInsteadOfAPage(): void
    {
        self::assertSame([
            '@context' => 'http://www.w3.org/ns/hydra/context.jsonld',
            '@type' => 'hydra:Collection',
            '@id' => '/_api/headless_pages',
            'hydra:totalItems' => 0,
            'hydra:member' => [],
            'hydra:view' => [
                '@type' => 'hydra:PartialCollectionView',
                'hydra:first' => '/_api/headless_pages?path=%2Fold-about&page=1',
                'hydra:last' => '/_api/headless_pages?path=%2Fold-about&page=0',
                'hydra:previous' => null,
                'hydra:next' => null,
            ],
            'redirect' => ['url' => 'http://localhost/about', 'statusCode' => 301],
        ], $this->lookUp('http://localhost/_api/headless_pages?path=/old-about'));
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function redirects(): array
    {
        return [
            'redirect before the page at the path' => ['/shortcuts/moved', 'https://example.org/moved', 307],
            'trailing slash' => ['/old-about/', 'http://localhost/about', 301],
            'regular expression' => ['/legacy/42', 'https://example.org/items/42', 302],
            'source host of the site' => ['/only-localhost', 'https://example.org/localhost', 301],
            'same host on another port' => ['/other-port', 'http://localhost:8443/about', 301],
        ];
    }

    #[Test]
    #[DataProvider('redirects')]
    public function aPathFindsItsRedirect(string $path, string $url, int $statusCode): void
    {
        $collection = $this->lookUp('http://localhost/_api/headless_pages?path=' . $path);

        self::assertSame([], $collection['hydra:member']);
        self::assertSame(['url' => $url, 'statusCode' => $statusCode], $collection['redirect']);
    }

    #[Test]
    public function thePathIsMatchedBelowTheBaseOfTheRequestLanguage(): void
    {
        self::assertSame(
            ['url' => 'http://localhost/de/ueber-uns', 'statusCode' => 301],
            $this->lookUp('http://localhost/de/_api/headless_pages?path=/alt')['redirect'],
        );
        self::assertArrayNotHasKey('redirect', $this->lookUp('http://localhost/_api/headless_pages?path=/alt'));
    }

    #[Test]
    public function aRelativeTargetGetsTheSchemeOfTheRequestOnABaseWithoutScheme(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/pages_sites.csv');

        self::assertSame(
            ['url' => 'http://scheme-less.localhost/about', 'statusCode' => 301],
            $this->lookUp('http://scheme-less.localhost/_api/headless_pages?path=/old-about')['redirect'],
        );
    }

    #[Test]
    public function aPageTargetIsLinkedLikeInTheFrontend(): void
    {
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/page.typoscript']);

        self::assertSame(
            ['url' => 'http://localhost/about', 'statusCode' => 301],
            $this->lookUp('http://localhost/_api/headless_pages?path=/old-home')['redirect'],
        );
    }

    /**
     * @return array<string, array{string, list<int>}>
     */
    public static function pathsWithoutRedirect(): array
    {
        return [
            'page' => ['/about', [2]],
            'unknown path' => ['/missing', []],
            'source host of another site' => ['/only-example-com', []],
            'disabled redirect' => ['/disabled', []],
            'scheduled redirect' => ['/scheduled', []],
            'redirect to itself' => ['/shortcuts/target', [1510]],
            'query string' => ['/old-about?x=1', []],
        ];
    }

    /**
     * @param list<int> $uids
     */
    #[Test]
    #[DataProvider('pathsWithoutRedirect')]
    public function aPathWithoutRedirectIsLookedUpAsBefore(string $path, array $uids): void
    {
        $collection = $this->lookUp('http://localhost/_api/headless_pages?path=' . rawurlencode($path));

        self::assertArrayNotHasKey('redirect', $collection);
        self::assertSame($uids, array_column($collection['hydra:member'], 'uid'));
    }

    #[Test]
    public function theRedirectIsTypedAsOptional(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame(['$ref' => '#/components/schemas/HeadlessPagesRedirect'], $schemas['HeadlessPagesCollection']['properties']['redirect']);
        self::assertNotContains('redirect', $schemas['HeadlessPagesCollection']['required'] ?? []);
        self::assertSame(['url', 'statusCode'], $schemas['HeadlessPagesRedirect']['required']);
        self::assertFalse($schemas['HeadlessPagesRedirect']['additionalProperties']);
    }

    /**
     * @return array<string, mixed>
     */
    private function lookUp(string $url): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());

        return $this->json($response);
    }
}
