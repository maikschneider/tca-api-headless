<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Sitemap;

use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessMarkdownHandler;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * headless_llms: the pages of Fixtures/pages*.csv on the site "main" in every
 * language, compared with the pages sitemap and the Markdown of each page; the
 * sites "llms-pages" (no content, sitemap or search) and "llms-only" (pages
 * without Markdown), "llms-markdown" (Markdown without pages) of Llms/llms.csv;
 * the site "second" with a frontend base and without search.
 */
final class LlmsTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'indexed_search'];

    private const LANGUAGES = ['' => 'English', 'de/' => 'German', 'fr/' => 'French', 'es/' => 'Spanish', 'it/' => 'Italian'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fe_groups', 'fe_users', 'pages_access', 'pages_meta', 'pages_languages', 'pages_error', 'pages_composition', 'Llms/llms'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    /**
     * @return \Generator<string, array{string}>
     */
    public static function languages(): \Generator
    {
        foreach (self::LANGUAGES as $prefix => $name) {
            yield $name => [$prefix];
        }
    }

    #[Test]
    #[DataProvider('languages')]
    public function theIndexListsThePagesOfThePagesSitemapInItsOrder(string $language): void
    {
        $sitemap = array_column($this->json($this->request('http://localhost/' . $language . '_api/headless_sitemap?sitemap=pages'))['urls'], 'loc');

        self::assertNotSame([], $sitemap);
        self::assertSame($sitemap, array_column($this->entries($this->llms('http://localhost/' . $language . '_api/headless_llms')), 'url'));
    }

    #[Test]
    public function hiddenNotIndexedUntranslatedAndOtherSitePagesStayOut(): void
    {
        $english = array_column($this->entries($this->llms('http://localhost/_api/headless_llms')), 'title', 'url');
        self::assertSame('Translated', $english['http://localhost/translated'] ?? null);
        foreach (['/not-indexed', '/hidden-from-search', '/access/members', '/access/hidden-section/page', '/other-page', '/storage'] as $absent) {
            self::assertArrayNotHasKey('http://localhost' . $absent, $english, $absent);
        }

        $german = array_column($this->entries($this->llms('http://localhost/de/_api/headless_llms')), 'title', 'url');
        self::assertSame('Übersetzt', $german['http://localhost/de/uebersetzt'] ?? null);
        self::assertArrayNotHasKey('http://localhost/de/untranslated', $german);
        self::assertArrayNotHasKey('http://localhost/de/verborgene-uebersetzung', $german);
    }

    #[Test]
    public function theIndexNamesTheSiteItsPagesAndItsApi(): void
    {
        self::assertSame(<<<'MARKDOWN'
            # Pages \[without\] content

            > Pages\
            > without their content

            ## Pages

            - [Llms pages](http://llms-pages.localhost/): Pages without their content
            - [With \[brackets\]](http://llms-pages.localhost/brackets): The child's abstract

            ## API

            - [OpenAPI document](http://llms-pages.localhost/_api/openapi.json): the contract of every resource of this API
            - [Pages as Markdown](http://llms-pages.localhost/_api/headless_markdown?path=/): the root page, any other by its path
            - [Full text](http://llms-pages.localhost/_api/headless_llms?full=1): this list with the Markdown of every page

            MARKDOWN, $this->llms('http://llms-pages.localhost/_api/headless_llms'));
    }

    #[Test]
    public function withoutWebsiteTitleTheRootPageInTheLanguageNamesTheSiteElseTheLanguageBase(): void
    {
        $headings = [];
        foreach (array_keys(self::LANGUAGES) as $language) {
            $headings[$language] = strstr($this->llms('http://localhost/' . $language . '_api/headless_llms'), "\n", true);
        }

        // The French root page is not translated, and French has no fallback.
        self::assertSame(['' => '# Home', 'de/' => '# Start', 'fr/' => '# http://localhost/fr/', 'es/' => '# Home', 'it/' => '# Home'], $headings);
    }

    #[Test]
    public function withoutWebsiteTitleTheRootPageNamesTheSite(): void
    {
        self::assertSame(<<<'MARKDOWN'
            # Llms only

            ## Pages

            - [Llms only](http://llms-only.localhost/)
            - [Only child](http://llms-only.localhost/child): Its description

            ## API

            - [OpenAPI document](http://llms-only.localhost/_api/openapi.json): the contract of every resource of this API

            MARKDOWN, $this->llms('http://llms-only.localhost/_api/headless_llms'));
    }

    #[Test]
    public function theApiLinksStayOnTheRequestHostAndListSitemapAndSearchWhereServed(): void
    {
        $main = $this->llms('http://localhost/de/_api/headless_llms');
        self::assertStringEndsWith(<<<'MARKDOWN'
            ## API

            - [OpenAPI document](http://localhost/de/_api/openapi.json): the contract of every resource of this API
            - [Pages sitemap](http://localhost/de/_api/headless_sitemap?sitemap=pages): the URLs of these pages as JSON
            - [Pages as Markdown](http://localhost/de/_api/headless_markdown?path=/): the root page, any other by its path
            - [Full text](http://localhost/de/_api/headless_llms?full=1): this list with the Markdown of every page
            - [Search](http://localhost/de/_api/headless_search): search the pages by the query parameter q

            MARKDOWN, $main);

        $second = $this->llms('http://second.localhost/_api/headless_llms');
        self::assertStringNotContainsString('headless_search', $second);
        self::assertStringContainsString('- [OpenAPI document](http://second.localhost/_api/openapi.json)', $second);
        $urls = array_column($this->entries($second), 'url');
        self::assertNotSame([], $urls);
        foreach ($urls as $url) {
            self::assertStringStartsWith('https://www.example.org/', $url);
        }
    }

    #[Test]
    #[DataProvider('languages')]
    public function theFullTextFollowsEveryPageWithItsMarkdown(string $language): void
    {
        $base = 'http://localhost/' . $language;
        $index = $this->llms($base . '_api/headless_llms');
        $pages = '';
        foreach ($this->entries($index) as ['title' => $title, 'url' => $url]) {
            $path = '/' . ltrim(substr($url, \strlen(rtrim($base, '/'))), '/');
            $pages .= '### [' . $title . '](' . $url . ")\n\n" . $this->llms($base . '_api/headless_markdown?path=' . rawurlencode($path)) . "\n";
        }
        [$head] = explode("## Pages\n", $index, 2);
        [, $api] = explode("## API\n", $index, 2);

        self::assertSame($head . "## Pages\n\n" . $pages . "## API\n" . $api, $this->llms($base . '_api/headless_llms?full=1'));
    }

    #[Test]
    public function theFullTextOfASiteWithoutContentHasNone(): void
    {
        $full = $this->llms('http://llms-pages.localhost/_api/headless_llms?full=1');

        self::assertStringContainsString("### [With \\[brackets\\]](http://llms-pages.localhost/brackets)\n\n# With \\[brackets\\]\n\n> The child's abstract\n\n## API\n", $full);
        self::assertStringNotContainsString('Not served', $full);
    }

    #[Test]
    public function aSiteWithoutMarkdownOrPagesHasNoFullText(): void
    {
        self::assertSame(404, $this->request('http://llms-only.localhost/_api/headless_llms?full=1')->getStatusCode());
        // Even without a page to write.
        self::assertSame("# Llms markdown\n\n## Pages\n\n## API\n\n- [OpenAPI document](http://llms-markdown.localhost/_api/openapi.json): the contract of every resource of this API\n", $this->llms('http://llms-markdown.localhost/_api/headless_llms'));
        self::assertSame(404, $this->request('http://llms-markdown.localhost/_api/headless_llms?full=1')->getStatusCode());
        self::assertSame(404, $this->request('http://pages-only.localhost/_api/headless_llms')->getStatusCode());
    }

    #[Test]
    public function aPreviewRequestGetsTheLiveFullText(): void
    {
        $preview = (new InternalRequest('http://llms-pages.localhost/_api/headless_llms?full=1'))->withAddedHeader('X-TCA-API-Preview', '1');
        $response = $this->executeFrontendSubRequest($preview, (new InternalRequestContext())->withBackendUserId(9500));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($this->llms('http://llms-pages.localhost/_api/headless_llms?full=1'), (string)$response->getBody());
        self::assertStringNotContainsString('Hidden', (string)$response->getBody());
    }

    #[Test]
    public function fullCanOnlyBeOne(): void
    {
        $response = $this->request('http://localhost/_api/headless_llms?full=0');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('The query parameter "full" can only be "1".', $this->json($response)['hydra:description']);
    }

    #[Test]
    public function theOpenApiDocumentTypesTheLlmsResponses(): void
    {
        $document = $this->openApiDocument('main');
        $get = $document['paths']['/_api/headless_llms']['get'];

        self::assertSame([200, 400, 403, 404, 500], array_keys($get['responses']));
        self::assertSame(['text/markdown'], array_keys($get['responses'][200]['content']));
        self::assertSame('string', $get['responses'][200]['content']['text/markdown']['schema']['type']);
        self::assertSame(['$ref' => '#/components/schemas/HydraError'], $get['responses'][400]['content']['application/ld+json']['schema']);
        self::assertSame([['full', 'query', false, ['type' => 'string', 'enum' => ['1']]]], array_map(
            static fn (array $parameter): array => [$parameter['name'], $parameter['in'], $parameter['required'], $parameter['schema']],
            $get['parameters'],
        ));
        self::assertSame([], preg_grep('/^HeadlessLlms/', array_map(strval(...), array_keys($document['components']['schemas']))));
    }

    private function llms(string $url): string
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());
        self::assertSame(HeadlessMarkdownHandler::CONTENT_TYPE, $response->getHeaderLine('Content-Type'));
        self::assertFalse($response->hasHeader('X-TCA-API-Cache'));

        return (string)$response->getBody();
    }

    /**
     * The list entries of the section "Pages".
     *
     * @return list<array{title: string, url: string}>
     */
    private function entries(string $llms): array
    {
        preg_match('/^## Pages\n\n(.*?)\n\n## API$/ms', $llms, $section);
        preg_match_all('/^- \[(.*)\]\((\S+)\)(?:: .*)?$/m', $section[1] ?? '', $entries, PREG_SET_ORDER);

        return array_map(static fn (array $entry): array => ['title' => stripslashes($entry[1]), 'url' => $entry[2]], $entries);
    }
}
