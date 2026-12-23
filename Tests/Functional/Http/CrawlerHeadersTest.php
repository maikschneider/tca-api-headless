<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Http;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * Answers of the add-on's resources stay out of search indexes and link the
 * contract and the llms.txt of the site; nothing else changes.
 */
final class CrawlerHeadersTest extends AbstractApiTestCase
{
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        // The instance is reused for every test: undo the settings an earlier test wrote.
        $this->writePagesOnlySettings('');
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function headlessAnswers(): iterable
    {
        yield 'a page' => ['http://localhost/_api/headless_pages/1', 200, 'http://localhost/_api'];
        yield 'a page in a language' => ['http://localhost/de/_api/headless_pages/1', 200, 'http://localhost/de/_api'];
        yield 'the path lookup in a language' => ['http://localhost/fr/_api/headless_pages?path=/fr/', 200, 'http://localhost/fr/_api'];
        yield 'a navigation' => ['http://localhost/_api/headless_navigation/1', 200, 'http://localhost/_api'];
        yield 'a page not found' => ['http://localhost/_api/headless_pages/999999', 404, 'http://localhost/_api'];
        yield 'a bad request' => ['http://localhost/_api/headless_navigation/1?depth=x', 400, 'http://localhost/_api'];
        yield 'a method not allowed' => ['http://localhost/_api/headless_content', 405, 'http://localhost/_api'];
        yield 'an own API prefix' => ['http://prefix.localhost/api/headless_bootstrap', 200, 'http://prefix.localhost/api'];
        yield 'a language on its own host' => ['http://hosts.example.de/_api/headless_bootstrap', 200, 'http://hosts.example.de/_api'];
    }

    #[Test]
    #[DataProvider('headlessAnswers')]
    public function anAnswerIsKeptOutOfIndexesAndLinksTheContractAndTheLlmsTxt(string $url, int $status, string $api): void
    {
        $response = $this->request($url);

        self::assertSame($status, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('noindex, nofollow', $response->getHeaderLine('X-Robots-Tag'));
        self::assertSame([
            '<' . $api . '/openapi.json>; rel="service-desc"; type="application/json"',
            '<' . $api . '/headless_llms>; rel="describedby"; type="text/markdown"',
        ], $response->getHeader('Link'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function linkedApis(): iterable
    {
        foreach (['http://localhost/_api', 'http://localhost/de/_api', 'http://localhost/fr/_api', 'http://prefix.localhost/api', 'http://hosts.example.de/_api'] as $api) {
            yield $api => [$api];
        }
    }

    #[Test]
    #[DataProvider('linkedApis')]
    public function theLinkedDocumentsAnswer(string $api): void
    {
        self::assertSame(200, $this->request($api . '/openapi.json')->getStatusCode());
        $llms = $this->request($api . '/headless_llms');
        self::assertSame(200, $llms->getStatusCode(), (string)$llms->getBody());
        self::assertStringStartsWith('text/markdown', $llms->getHeaderLine('Content-Type'));
    }

    #[Test]
    public function theLlmsTxtIsLinkedOnlyWhereTheSiteServesIt(): void
    {
        $response = $this->request('http://pages-only.localhost/_api/headless_pages/500');

        self::assertSame('noindex, nofollow', $response->getHeaderLine('X-Robots-Tag'));
        self::assertSame(['<http://pages-only.localhost/_api/openapi.json>; rel="service-desc"; type="application/json"'], $response->getHeader('Link'));
    }

    #[Test]
    public function aDisabledOpenApiDocumentIsNotLinked(): void
    {
        $this->writePagesOnlySettings("  openApiExposed: DISABLED\n");

        $response = $this->request('http://pages-only.localhost/_api/headless_pages/500');

        self::assertSame(404, $this->request('http://pages-only.localhost/_api/openapi.json')->getStatusCode());
        self::assertSame('noindex, nofollow', $response->getHeaderLine('X-Robots-Tag'));
        self::assertSame([], $response->getHeader('Link'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function otherAnswers(): iterable
    {
        yield 'the entrypoint' => ['http://localhost/_api/'];
        yield 'the OpenAPI document' => ['http://localhost/_api/openapi.json'];
        yield 'an unknown resource' => ['http://localhost/_api/pages'];
        yield 'a frontend path' => ['http://localhost/headless_pages'];
        yield 'a site without the add-on' => ['http://other.localhost/_api/headless_pages/10'];
    }

    #[Test]
    #[DataProvider('otherAnswers')]
    public function otherAnswersAreLeftAlone(string $url): void
    {
        $response = $this->request($url);

        self::assertFalse($response->hasHeader('X-Robots-Tag'));
        foreach ($response->getHeader('Link') as $link) {
            self::assertStringContainsString('hydra', $link);
        }
    }

    #[Test]
    public function aSiteWithoutTheApiIsLeftAlone(): void
    {
        $this->writePagesOnlySettings("  enabled: false\n");

        $response = $this->request('http://pages-only.localhost/_api/headless_pages/500');

        self::assertStringNotContainsString('hydra', (string)$response->getBody());
        self::assertFalse($response->hasHeader('X-Robots-Tag'));
        self::assertFalse($response->hasHeader('Link'));
    }

    #[Test]
    public function aCorsPreflightStillPasses(): void
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest('http://localhost/_api/headless_forms/1'))
                ->withMethod('OPTIONS')
                ->withHeader('Origin', 'http://localhost:4321')
                ->withHeader('Access-Control-Request-Method', 'POST')
                ->withHeader('Access-Control-Request-Headers', 'content-type'),
        );

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('http://localhost:4321', $response->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertStringContainsString('POST', $response->getHeaderLine('Access-Control-Allow-Methods'));
        self::assertStringContainsString('Link', $this->request('http://localhost/_api/headless_bootstrap')->getHeaderLine('Access-Control-Expose-Headers'));
    }

    private function writePagesOnlySettings(string $tcaApiSettings): void
    {
        file_put_contents(
            $this->instancePath . '/typo3conf/sites/pages-only/settings.yaml',
            "tca_api:\n  allowedResources: headless_pages\n" . $tcaApiSettings,
        );
        // The site configuration of an earlier request is cached.
        $this->get(CacheManager::class)->getCache('core')->flush();
    }
}
