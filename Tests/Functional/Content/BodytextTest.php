<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Serializes the content fixtures through the show endpoint the content_show
 * fixture extension adds to headless_content.
 */
final class BodytextTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/content_show',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['tt_content', 'sys_file_storage', 'sys_file'] as $table) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $table . '.csv');
        }
    }

    #[Test]
    public function richTextBecomesPortableTextWithAbsoluteLinks(): void
    {
        $content = $this->content('http://localhost/_api/headless_content/1');

        $blocks = $content['bodytext'];
        self::assertSame(
            [['h2', null, 'Intro'], ['normal', null, null], ['normal', 'bullet', 'one'], ['normal', 'bullet', 'two']],
            array_map(static fn (array $block): array => [
                $block['style'],
                $block['listItem'] ?? null,
                \count($block['children']) === 1 ? $block['children'][0]['text'] : null,
            ], $blocks),
        );

        $links = array_column($blocks[1]['markDefs'], 'href', '_key');
        self::assertSame([
            'http://localhost/about',
            'http://localhost/contact',
            'http://localhost/fileadmin/brochure.pdf',
            'mailto:info@example.org',
        ], array_values($links));

        $spans = array_map(
            static fn (array $span): array => [implode(',', array_map(static fn (string $mark): string => $links[$mark] ?? $mark, $span['marks'])), $span['text']],
            $blocks[1]['children'],
        );
        self::assertSame([
            ['', 'Hello '],
            ['strong', 'world'],
            ['', ', see '],
            ['http://localhost/about', 'About'],
            ['', ', a missing page, '],
            ['http://localhost/contact', 'contact'],
            ['', ', '],
            ['http://localhost/fileadmin/brochure.pdf', 'the brochure'],
            ['', ', '],
            ['mailto:info@example.org', 'mail'],
            ['', ' and no script.'],
        ], $spans);
    }

    #[Test]
    public function textAndMediaBodytextIsPortableText(): void
    {
        $content = $this->content('http://localhost/_api/headless_content/2');

        self::assertSame(
            [['_key' => 'k0', '_type' => 'link', 'href' => 'https://example.org/article', 'target' => '_blank', 'title' => 'Opens in a new window']],
            $content['bodytext'][0]['markDefs'],
        );
        self::assertSame(['Read ', 'the article', '.'], array_column($content['bodytext'][0]['children'], 'text'));
    }

    #[Test]
    public function pageLinksFollowTheRequestLanguage(): void
    {
        $content = $this->content('http://localhost/de/_api/headless_content/1');

        self::assertSame('Rich text DE', $content['header']);
        self::assertSame(
            [['_key' => 'k0', '_type' => 'link', 'href' => 'http://localhost/de/ueber-uns', 'target' => null, 'title' => 'Über uns']],
            $content['bodytext'][0]['markDefs'],
        );
    }

    #[Test]
    public function theHeaderLinkCarriesItsTargetAndTitle(): void
    {
        self::assertSame(
            ['href' => 'http://localhost/about', 'target' => '_blank', 'title' => 'About us'],
            $this->content('http://localhost/_api/headless_content/7')['header_link'],
        );
        self::assertSame(
            ['href' => 'http://localhost/de/ueber-uns', 'target' => null, 'title' => null],
            $this->content('http://localhost/de/_api/headless_content/7')['header_link'],
        );
        self::assertNull($this->content('http://localhost/_api/headless_content/1')['header_link']);
    }

    #[Test]
    public function bulletsBecomeItems(): void
    {
        $bullets = $this->content('http://localhost/_api/headless_content/3');
        self::assertSame(0, $bullets['bullets_type']);
        self::assertSame(['one', 'two', 'three'], $bullets['bodytext']);

        $definitions = $this->content('http://localhost/_api/headless_content/4');
        self::assertSame(2, $definitions['bullets_type']);
        self::assertSame([
            ['term' => 'Term A', 'definition' => 'Definition A'],
            ['term' => 'Term B', 'definition' => 'Definition B'],
        ], $definitions['bodytext']);
    }

    #[Test]
    public function tablesBecomeRows(): void
    {
        $table = $this->content('http://localhost/_api/headless_content/5');
        self::assertSame('Ages', $table['table_caption']);
        self::assertSame(1, $table['table_header_position']);
        self::assertSame(['head' => ['Name', 'Age'], 'body' => [['Anna', '30'], ['Ben', '40'], ['', '']], 'foot' => ['Sum', '70']], $table['bodytext']);

        $semicolons = $this->content('http://localhost/_api/headless_content/6');
        self::assertSame(['head' => [], 'body' => [['a;b', 'c'], ['1', '2']], 'foot' => []], $semicolons['bodytext']);
    }

    #[Test]
    public function typesWithoutBodytextDontSendIt(): void
    {
        self::assertArrayNotHasKey('bodytext', $this->content('http://localhost/_api/headless_content/7'));
        self::assertSame([], $this->content('http://localhost/_api/headless_content/8')['bodytext']);
    }

    #[Test]
    public function noResponseContainsMarkup(): void
    {
        $urls = ['http://localhost/de/_api/headless_content/1'];
        foreach (range(1, 8) as $uid) {
            $urls[] = 'http://localhost/_api/headless_content/' . $uid;
        }

        foreach ($urls as $url) {
            $strings = [];
            $content = $this->content($url);
            array_walk_recursive($content, static function (mixed $value) use (&$strings): void {
                if (\is_string($value)) {
                    $strings[] = $value;
                }
            });
            foreach ($strings as $string) {
                self::assertDoesNotMatchRegularExpression('/<\/?[a-z][^>]*>/i', $string, $url);
            }
        }
    }

    #[Test]
    public function aCodeBlockKeepsItsLanguageAndWhitespace(): void
    {
        self::assertSame([
            ['_type' => 'code', '_key' => 'k5', 'language' => 'yaml', 'code' => "tca_api_headless:\n    enabled: true"],
            ['_type' => 'code', '_key' => 'k6', 'code' => "if (a && b) {\n    run();\n}"],
        ], \array_slice($this->content('http://localhost/_api/headless_content/2')['bodytext'], 1, 2));
        self::assertMatchesSchema($this->openApiDocument('main'), 'HeadlessPagesRead', $this->request('http://localhost/_api/headless_pages/1'));
    }

    #[Test]
    public function aTableKeepsItsRowsCellsMarksAndSafeLinks(): void
    {
        $table = $this->content('http://localhost/_api/headless_content/2')['bodytext'][3];

        self::assertSame(['table', 'Formulas'], [$table['_type'], $table['caption']['children'][0]['text']]);
        self::assertSame([
            [true, [[true, 1, 1, 'Element'], [true, 1, 1, 'Formula']]],
            [false, [[true, 1, 1, 'Water'], [false, 1, 1, 'H|2|O, see |About| and more']]],
            [false, [[false, 2, 1, 'E = mc|2']]],
        ], array_map(static fn (array $row): array => [$row['header'], array_map(
            static fn (array $cell): array => [$cell['header'], $cell['colSpan'], $cell['rowSpan'], implode('|', array_column($cell['children'], 'text'))],
            $row['cells'],
        )], $table['rows']));

        $water = $table['rows'][1]['cells'][1];
        self::assertSame(['http://localhost/about'], array_column($water['markDefs'], 'href'));
        self::assertSame([[], ['sub'], [], [$water['markDefs'][0]['_key']], []], array_column($water['children'], 'marks'));
        self::assertSame([[], ['sup']], array_column($table['rows'][2]['cells'][0]['children'], 'marks'));
        self::assertMatchesSchema($this->openApiDocument('main'), 'HeadlessPagesRead', $this->request('http://localhost/_api/headless_pages/1'));
    }

    #[Test]
    public function theBodytextIsTypedPerContentType(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        $bodytext = static fn (string $type): ?array => $schemas['HeadlessContent' . $type . 'Read']['properties']['bodytext'] ?? null;
        self::assertSame(['$ref' => '#/components/schemas/PortableText'], $bodytext('Text'));
        self::assertSame(['$ref' => '#/components/schemas/PortableText'], $bodytext('Textmedia'));
        self::assertSame(['$ref' => '#/components/schemas/HeadlessBulletList'], $bodytext('Bullets'));
        self::assertSame(['$ref' => '#/components/schemas/HeadlessTable'], $bodytext('Table'));
        self::assertNull($bodytext('Header'));

        foreach (['PortableText', 'PortableTextBlock', 'PortableTextCode', 'PortableTextTable', 'PortableTextTableRow', 'PortableTextTableCell', 'PortableTextInline', 'PortableTextSpan', 'PortableTextLink', 'HeadlessBulletList', 'HeadlessTable'] as $name) {
            self::assertArrayHasKey($name, $schemas);
        }
        self::assertSame(['$ref' => '#/components/schemas/PortableTextLink'], $schemas['PortableTextBlock']['properties']['markDefs']['items']);
        self::assertSame(['_type', '_key', 'code'], $schemas['PortableTextCode']['required']);
        self::assertSame(['_type', '_key', 'rows'], $schemas['PortableTextTable']['required']);
        self::assertSame(['_key', 'header', 'colSpan', 'rowSpan', 'markDefs', 'children'], $schemas['PortableTextTableCell']['required']);
    }

    #[Test]
    public function aSiteWithoutTheAddOnGetsNoBodytextSchemas(): void
    {
        $schemas = $this->openApiDocument('other')['components']['schemas'] ?? [];

        self::assertArrayNotHasKey('HeadlessContentRead', $schemas);
        self::assertArrayNotHasKey('PortableText', $schemas);
        self::assertArrayNotHasKey('HeadlessTable', $schemas);
    }

    /**
     * @return array<string, mixed>
     */
    private function content(string $url): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());

        return $this->json($response);
    }
}
