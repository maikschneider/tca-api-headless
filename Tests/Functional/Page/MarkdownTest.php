<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessMarkdownHandler;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * headless_markdown, fixture Markdown/markdown.csv: page 9400 with every
 * built-in content type in the regions main and aside, a shortcut to storage
 * page 9401 and a menu of its subpages 9402 and 9403; page 9405 with an
 * abstract only, hidden page 9406, none of them translated. Containers come
 * from the grid site of Container/grid.csv (fixture extension headless_grid).
 */
final class MarkdownTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'workspaces'];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        'b13/container',
        __DIR__ . '/../Fixtures/Extensions/headless_grid',
    ];

    private const ADMIN = 9400;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Markdown/markdown', 'sys_file_storage', 'sys_file', 'pages_ctypes', 'tt_content_ctypes', 'Container/grid', 'pages_sites', 'pages_error'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function aPageIsWrittenWithItsContentInOrder(): void
    {
        self::assertSame(<<<'MARKDOWN'
            # Markdown

            > What the page is about

            # Rich text

            ## Overview

            Some **bold**, *italic*, ``co`de``, ~~gone~~ and [a **linked** word](https://example.org/docs).\
            Next line: 5 \* 3 \[x\]

            > Quoted

            - One
              - One A
            - Two

            1. First
            2. Second

            ````php
            echo '```';
            ````

            Sizes

            | Size | Price |
            | --- | --- |
            | S\|M | 5 |

            \# Not a heading

            ### [Third level](http://localhost/markdown/first)

            Below it

            ## Bullets

            - One
            - Two

            ## Numbered

            1. First
            2. Second

            ## Definitions

            - **Term**: Its definition

            ## Prices

            Price list

            | Size | Price |
            | --- | --- |
            | S | 5 \* |
            | Total | 5 |

            ## Picture

            Text first

            ![An alternative](http://localhost/fileadmin/og-image.png)

            ## Downloads

            [The brochure](http://localhost/fileadmin/brochure.pdf)

            ## Embed

            Raw markup and a link

            ## Shared

            ## Stored

            Stored text

            ## Subpages

            - [First subpage](http://localhost/markdown/first)
            - [Second subpage](http://localhost/markdown/second)

            ## Aside

            Beside the content

            MARKDOWN, $this->markdown('http://localhost/_api/headless_markdown/9400'));
    }

    #[Test]
    public function thePathFindsThePageLikeTheLookup(): void
    {
        self::assertSame($this->markdown('http://localhost/_api/headless_markdown/9400'), $this->markdown('http://localhost/_api/headless_markdown?path=/markdown'));
        self::assertSame("# First subpage\n", $this->markdown('http://localhost/_api/headless_markdown?path=' . rawurlencode('/markdown/first/')));
    }

    #[Test]
    public function withoutDescriptionTheAbstractIsQuoted(): void
    {
        self::assertSame("# Abstract only\n\n> The abstract\n", $this->markdown('http://localhost/_api/headless_markdown/9405'));
    }

    #[Test]
    public function aTranslationIsWrittenInTheRequestLanguage(): void
    {
        self::assertSame(
            "# Inhaltstypen\n\n## Geteilt\n\n## Geteilter Text\n\nGeteilt\n",
            $this->markdown('http://localhost/de/_api/headless_markdown/900'),
        );
    }

    #[Test]
    public function containersAreWrittenWithTheContentOfTheirRegions(): void
    {
        self::assertSame(<<<'MARKDOWN'
            # Grid home

            ## Intro

            Intro

            ## Columns

            ## Left first

            Left

            ## Nested section

            ## Deep divider

            ## Deep text

            Deep

            ## Left second

            Left

            ## Right

            Right

            ## Shared grid

            ## Stored section

            ## Stored text

            Stored

            ## Looping

            ## Back to the loop

            MARKDOWN, $this->markdown('http://grid.localhost/_api/headless_markdown/5000'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pagesNotServed(): iterable
    {
        yield 'an unknown page' => ['http://localhost/_api/headless_markdown/99999', 'http://localhost/_api/headless_pages/99999'];
        yield 'a hidden page' => ['http://localhost/_api/headless_markdown/9406', 'http://localhost/_api/headless_pages/9406'];
        yield 'a folder' => ['http://localhost/_api/headless_markdown/9401', 'http://localhost/_api/headless_pages/9401'];
        yield 'an untranslated page' => ['http://localhost/de/_api/headless_markdown/9400', 'http://localhost/de/_api/headless_pages/9400'];
        yield 'an unknown path' => ['http://localhost/_api/headless_markdown?path=/missing', 'http://localhost/_api/headless_pages?path=/missing'];
        yield 'the path of a hidden page' => ['http://localhost/_api/headless_markdown?path=/hidden-markdown', 'http://localhost/_api/headless_pages?path=/hidden-markdown'];
        yield 'a path in a language without the page' => ['http://localhost/de/_api/headless_markdown?path=/markdown', 'http://localhost/de/_api/headless_pages?path=/markdown'];
    }

    #[Test]
    #[DataProvider('pagesNotServed')]
    public function whatHeadlessPagesDoesNotServeIsNotFound(string $markdownUrl, string $pagesUrl): void
    {
        $pages = $this->request($pagesUrl);
        if ($pages->getStatusCode() === 200) {
            self::assertSame([], $this->json($pages)['hydra:member'] ?? 'a page', $pagesUrl);
        } else {
            self::assertSame(404, $pages->getStatusCode(), $pagesUrl);
        }

        $response = $this->request($markdownUrl);
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/ld+json', $response->getHeaderLine('Content-Type'));
        self::assertSame('hydra:Error', $this->json($response)['@type']);
        self::assertArrayNotHasKey('errorPage', $this->json($response));
    }

    #[Test]
    public function thePathIsRequired(): void
    {
        $response = $this->request('http://localhost/_api/headless_markdown');

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('The query parameter "path" is required.', $this->json($response)['hydra:description']);
    }

    #[Test]
    public function thePreviewHeaderShowsAHiddenPageToABackendUser(): void
    {
        $preview = static fn (string $url): InternalRequest => (new InternalRequest($url))->withAddedHeader('X-TCA-API-Preview', '1');
        $context = (new InternalRequestContext())->withBackendUserId(self::ADMIN);

        self::assertSame(403, $this->executeFrontendSubRequest($preview('http://localhost/_api/headless_markdown/9406'))->getStatusCode());
        foreach (['http://localhost/_api/headless_markdown/9406', 'http://localhost/_api/headless_markdown?path=/hidden-markdown'] as $url) {
            $response = $this->executeFrontendSubRequest($preview($url), $context);
            self::assertSame("# Hidden markdown\n", $this->body($response), $url);
            // TYPO3 13.4 sends "no-cache, no-store" for every response with a backend session.
            self::assertStringContainsString('no-store', $response->getHeaderLine('Cache-Control'));
        }
    }

    #[Test]
    public function aSiteThatDoesNotListTheResourceDoesNotServeIt(): void
    {
        self::assertSame(404, $this->request('http://pages-only.localhost/_api/headless_markdown/500')->getStatusCode());
        self::assertSame(200, $this->request('http://pages-only.localhost/_api/headless_pages/500')->getStatusCode());
    }

    #[Test]
    public function aSiteThatDoesNotServeHeadlessPagesServesNoMarkdown(): void
    {
        foreach (['http://markdown-only.localhost/_api/headless_markdown/9430', 'http://markdown-only.localhost/_api/headless_markdown?path=/'] as $url) {
            self::assertSame(404, $this->request($url)->getStatusCode(), $url);
        }
    }

    #[Test]
    public function theOpenApiDocumentTypesTheMarkdownResponses(): void
    {
        $document = $this->openApiDocument('main');
        $markdown = ['type' => 'string', 'description' => 'The title as heading, the description (else the abstract) as block quote, then the content of the regions in their order (CommonMark with GFM tables).'];

        foreach (['/_api/headless_markdown' => [200, 400, 403, 404, 500], '/_api/headless_markdown/{uid}' => [200, 403, 404, 500]] as $path => $statuses) {
            $get = $document['paths'][$path]['get'];
            self::assertSame($statuses, array_keys($get['responses']), $path);
            self::assertSame(['text/markdown' => ['schema' => $markdown]], $get['responses'][200]['content'], $path);
            self::assertSame(['$ref' => '#/components/schemas/HydraError'], $get['responses'][404]['content']['application/ld+json']['schema'], $path);
        }
        self::assertSame(
            [['path', 'query', true], ['X-TCA-API-Preview', 'header', false]],
            array_map(static fn (array $parameter): array => [$parameter['name'], $parameter['in'], $parameter['required'] ?? false], $document['paths']['/_api/headless_markdown']['get']['parameters']),
        );
        self::assertSame(['X-TCA-API-Preview'], array_column($document['paths']['/_api/headless_markdown/{uid}']['get']['parameters'], 'name'));
        self::assertSame([], preg_grep('/^HeadlessMarkdown/', array_map(strval(...), array_keys($document['components']['schemas']))));
    }

    private function markdown(string $url): string
    {
        return $this->body($this->request($url));
    }

    private function body(ResponseInterface $response): string
    {
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame(HeadlessMarkdownHandler::CONTENT_TYPE, $response->getHeaderLine('Content-Type'));
        self::assertFalse($response->hasHeader('X-TCA-API-Cache'));

        return (string)$response->getBody();
    }
}
