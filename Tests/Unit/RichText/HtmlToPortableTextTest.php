<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\RichText;

use MaikSchneider\TcaApiHeadless\RichText\HtmlToPortableText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class HtmlToPortableTextTest extends UnitTestCase
{
    private HtmlToPortableText $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new HtmlToPortableText();
    }

    #[Test]
    public function blankInputYieldsNoBlocks(): void
    {
        self::assertSame([], $this->subject->convert(" \n "));
        self::assertSame([], $this->subject->convert('<p> </p>'));
    }

    #[Test]
    public function aParagraphBecomesANormalBlock(): void
    {
        self::assertSame([
            [
                '_type' => 'block',
                '_key' => 'k0',
                'style' => 'normal',
                'markDefs' => [],
                'children' => [
                    ['_type' => 'span', '_key' => 'k1', 'marks' => [], 'text' => 'Hello world'],
                ],
            ],
        ], $this->subject->convert('<p>Hello world</p>'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function blockStyles(): array
    {
        return [
            'h1' => ['<h1>x</h1>', 'h1'],
            'h2' => ['<h2>x</h2>', 'h2'],
            'h6' => ['<h6>x</h6>', 'h6'],
            'blockquote' => ['<blockquote>x</blockquote>', 'blockquote'],
        ];
    }

    #[Test]
    #[DataProvider('blockStyles')]
    public function blockElementsKeepTheirStyle(string $html, string $style): void
    {
        $result = $this->subject->convert($html);

        self::assertCount(1, $result);
        self::assertSame($style, $result[0]['style']);
        self::assertSame('x', $result[0]['children'][0]['text']);
    }

    #[Test]
    public function aBlockquoteKeepsItsParagraphsAndLists(): void
    {
        $result = $this->subject->convert('<blockquote><p>First.</p><p>Second.</p><ul><li>item</li></ul></blockquote><p>After</p>');

        self::assertSame([
            ['blockquote', null, 'First.'],
            ['blockquote', null, 'Second.'],
            ['blockquote', 'bullet', 'item'],
            ['normal', null, 'After'],
        ], array_map(
            static fn (array $block): array => [$block['style'], $block['listItem'] ?? null, $block['children'][0]['text']],
            $result,
        ));
    }

    #[Test]
    public function paragraphsInAListItemAreSeparatedByALineBreak(): void
    {
        $result = $this->subject->convert('<ul><li><p>first</p><p><strong>second</strong></p></li></ul>');

        self::assertCount(1, $result);
        self::assertSame([[[], "first\n"], [['strong'], 'second']], $this->spans($result[0]));

        $mixed = $this->subject->convert('<ul><li><p>First</p>Second <div>Third</div></li></ul>');
        self::assertSame([[[], "First\nSecond\nThird"]], $this->spans($mixed[0]));
    }

    #[Test]
    public function inlineFormattingBecomesDecorators(): void
    {
        $result = $this->subject->convert('<p>a <strong>b</strong> <em>c</em> <b><i>d</i></b> <u>e</u> <s>f</s> <del>g</del> <code>h</code></p>');

        self::assertSame([
            [[], 'a '],
            [['strong'], 'b'],
            [[], ' '],
            [['em'], 'c'],
            [[], ' '],
            [['strong', 'em'], 'd'],
            [[], ' '],
            [['underline'], 'e'],
            [[], ' '],
            [['strike-through'], 'f'],
            [[], ' '],
            [['strike-through'], 'g'],
            [[], ' '],
            [['code'], 'h'],
        ], $this->spans($result[0]));
    }

    #[Test]
    public function aLinkBecomesAnAnnotation(): void
    {
        $result = $this->subject->convert('<p>see <a href="https://example.org/team">the <strong>team</strong></a></p>');

        self::assertSame([['_key' => 'k0', '_type' => 'link', 'href' => 'https://example.org/team', 'target' => null, 'title' => null]], $result[0]['markDefs']);
        self::assertSame([
            [[], 'see '],
            [['k0'], 'the '],
            [['k0', 'strong'], 'team'],
        ], $this->spans($result[0]));
    }

    #[Test]
    public function aLinkKeepsItsTargetAndTitle(): void
    {
        $result = $this->subject->convert(
            '<p><a href="https://example.org/a" target="_blank" title="Team &amp; more">a</a> <a href="https://example.org/b" target=" " title="">b</a> <a href="https://example.org/c" title="0">c</a></p>',
        );

        self::assertSame([
            ['_key' => 'k0', '_type' => 'link', 'href' => 'https://example.org/a', 'target' => '_blank', 'title' => 'Team & more'],
            ['_key' => 'k1', '_type' => 'link', 'href' => 'https://example.org/b', 'target' => null, 'title' => null],
            ['_key' => 'k2', '_type' => 'link', 'href' => 'https://example.org/c', 'target' => null, 'title' => '0'],
        ], $result[0]['markDefs']);
    }

    #[Test]
    public function theLinkResolverMapsEveryHref(): void
    {
        $result = $this->subject->convert(
            '<p><a href="t3://page?uid=2">About</a> and <a href="t3://page?uid=999">gone</a></p>',
            static fn (string $href): ?string => $href === 't3://page?uid=2' ? 'https://example.org/about' : null,
        );

        self::assertSame([['_key' => 'k0', '_type' => 'link', 'href' => 'https://example.org/about', 'target' => null, 'title' => null]], $result[0]['markDefs']);
        self::assertSame([
            [['k0'], 'About'],
            [[], ' and gone'],
        ], $this->spans($result[0]));
    }

    #[Test]
    public function aLinkWithoutHrefKeepsItsText(): void
    {
        $result = $this->subject->convert('<p><a name="top">Top</a></p>');

        self::assertSame([], $result[0]['markDefs']);
        self::assertSame([[[], 'Top']], $this->spans($result[0]));
    }

    #[Test]
    public function listsBecomeListItems(): void
    {
        $result = $this->subject->convert('<ul><li>one</li><li>two<ol><li>two.a</li></ol></li></ul><ol><li>first</li></ol>');

        self::assertSame([
            ['bullet', 1, 'one'],
            ['bullet', 1, 'two'],
            ['number', 2, 'two.a'],
            ['number', 1, 'first'],
        ], array_map(
            static fn (array $block): array => [$block['listItem'], $block['level'], $block['children'][0]['text']],
            $result,
        ));
    }

    #[Test]
    public function contentAfterANestedListKeepsItsPlace(): void
    {
        $result = $this->subject->convert('<ul><li><p>Before</p><ul><li>Nested</li></ul><p>After</p></li><li>Next</li></ul>');

        self::assertSame([
            [1, 'Before'],
            [2, 'Nested'],
            [1, 'After'],
            [1, 'Next'],
        ], array_map(static fn (array $block): array => [$block['level'], $block['children'][0]['text']], $result));
    }

    #[Test]
    public function preformattedTextKeepsItsWhitespace(): void
    {
        $result = $this->subject->convert("<pre>if  (ready)\n  <em>run</em>();\n</pre><p>a   b</p><ul><li>see <pre>x  y</pre></li></ul>");

        self::assertCount(3, $result);
        self::assertSame([[[], "if  (ready)\n  "], [['em'], 'run'], [[], '();']], $this->spans($result[0]));
        self::assertSame([[[], 'a b']], $this->spans($result[1]));
        self::assertSame("see\nx  y", implode('', array_column($result[2]['children'], 'text')));
    }

    #[Test]
    public function aCodeBlockKeepsItsTextAndLanguage(): void
    {
        $result = $this->subject->convert(
            "<pre><code class=\"hljs language-php\">  if (\$a &lt; 1) {\r\n\t<span>run</span>();<br>}\n\n</code></pre>"
            . "<pre>\n<code>&lt;p&gt;plain&lt;/p&gt;</code>\n</pre>",
        );

        self::assertSame([
            ['_type' => 'code', '_key' => 'k0', 'language' => 'php', 'code' => "  if (\$a < 1) {\n\trun();\n}"],
            ['_type' => 'code', '_key' => 'k1', 'code' => '<p>plain</p>'],
        ], $result);
    }

    #[Test]
    public function aCodeBlockNeverContainsMarkup(): void
    {
        $result = $this->subject->convert('<pre><code class="language-html"><b>a</b><script>alert(1)</script><a href="https://example.org">b</a><style>p{}</style></code></pre>');

        self::assertSame([['_type' => 'code', '_key' => 'k0', 'language' => 'html', 'code' => 'ab']], $result);
    }

    #[Test]
    public function onlyAPreAroundASingleCodeElementIsACodeBlock(): void
    {
        $result = $this->subject->convert(
            '<pre>see <code>a</code></pre><pre><code>b</code><code>c</code></pre><p><code class="language-php">d</code></p>'
            . '<pre><code> </code></pre><blockquote><pre><code class="language-bash">e</code></pre></blockquote>',
        );

        self::assertSame(['block', 'block', 'block', 'code'], array_column($result, '_type'));
        self::assertSame([[[], 'see '], [['code'], 'a']], $this->spans($result[0]));
        self::assertSame([[['code'], 'bc']], $this->spans($result[1]));
        self::assertSame([[['code'], 'd']], $this->spans($result[2]));
        self::assertSame(['_type' => 'code', '_key' => $result[3]['_key'], 'language' => 'bash', 'code' => 'e'], $result[3]);
    }

    #[Test]
    public function aCodeBlockInAListItemEndsTheItem(): void
    {
        $result = $this->subject->convert('<ul><li>Run <pre><code class="language-bash">make  all</code></pre>then <em>wait</em></li><li>Done</li></ul>');

        self::assertSame(['block', 'code', 'block', 'block'], array_column($result, '_type'));
        self::assertSame([[[], 'Run']], $this->spans($result[0]));
        self::assertSame(['bash', 'make  all'], [$result[1]['language'], $result[1]['code']]);
        self::assertSame([[[], 'then '], [['em'], 'wait']], $this->spans($result[2]));
        self::assertSame(['bullet', 'bullet', 'bullet'], array_column([$result[0], $result[2], $result[3]], 'listItem'));
    }

    #[Test]
    public function aCodeBlockNeedsBothTags(): void
    {
        $result = $this->subject->convert('<pre><code class="language-php">a  b</code></pre>', null, ['pre']);

        self::assertSame([[[], 'a  b']], $this->spans($result[0]));
    }

    #[Test]
    public function aLineBreakBecomesANewline(): void
    {
        $result = $this->subject->convert("<p>line1<br>\n  line2</p>");

        self::assertSame([[[], "line1\nline2"]], $this->spans($result[0]));
    }

    #[Test]
    public function sourceWhitespaceCollapsesLikeHtml(): void
    {
        $result = $this->subject->convert("\n<p>\n  a\n  <strong> b </strong>  c\n</p>\n\n<p>d</p>\n");

        self::assertCount(2, $result);
        self::assertSame([[[], 'a '], [['strong'], 'b '], [[], 'c']], $this->spans($result[0]));
        self::assertSame([[[], 'd']], $this->spans($result[1]));
    }

    #[Test]
    public function inlineContentOutsideABlockBecomesANormalBlock(): void
    {
        $result = $this->subject->convert('loose <em>text</em><p>para</p>tail');

        self::assertSame(['normal', 'normal', 'normal'], array_column($result, 'style'));
        self::assertSame([[[], 'loose '], [['em'], 'text']], $this->spans($result[0]));
        self::assertSame([[[], 'para']], $this->spans($result[1]));
        self::assertSame([[[], 'tail']], $this->spans($result[2]));
    }

    #[Test]
    public function containersAreUnwrapped(): void
    {
        $result = $this->subject->convert('<div class="x"><h2>Title</h2><p>Body</p></div>');

        self::assertSame(['h2', 'normal'], array_column($result, 'style'));
    }

    #[Test]
    public function noMarkupSurvives(): void
    {
        $result = $this->subject->convert(
            '<p><span class="c">a</span><img src="x.png" alt="img"><script>alert(1)</script><style>p{}</style>b &lt;i&gt;</p>'
            . '<table><tr><td>c</td></tr></table>',
        );

        self::assertSame([[[], 'ab <i>']], $this->spans($result[0]));
        self::assertSame([[[], 'c']], $this->spans($result[1]));
    }

    #[Test]
    public function tagsOutsideTheListKeepOnlyTheirText(): void
    {
        $result = $this->subject->convert(
            '<h2>Title</h2><blockquote>Quote</blockquote><ul><li>One</li></ul><p><strong>a</strong> <u>b</u> <a href="https://example.org">c</a><br>d</p><pre>e  f</pre>',
            null,
            ['p', 'strong', 'br'],
        );

        self::assertSame(['normal'], array_values(array_unique(array_column($result, 'style'))));
        self::assertSame([], array_column($result, 'listItem'));
        self::assertSame([[[], 'Title']], $this->spans($result[0]));
        self::assertSame([[[], 'Quote']], $this->spans($result[1]));
        self::assertSame([[[], 'One']], $this->spans($result[2]));
        self::assertSame([[['strong'], 'a'], [[], " b c\nd"]], $this->spans($result[3]));
        self::assertSame([], $result[3]['markDefs']);
        self::assertSame([[[], 'e f']], $this->spans($result[4]));
        self::assertSame([[[], 'a b']], $this->spans($this->subject->convert('<p>a<br>b</p>', null, ['p'])[0]));
    }

    #[Test]
    public function aNestedListOutsideTheListIsTextOfItsItem(): void
    {
        $result = $this->subject->convert('<ul><li>a<ol><li>b</li></ol></li></ul>', null, ['ul', 'li']);

        self::assertCount(1, $result);
        self::assertSame(['bullet', 1], [$result[0]['listItem'], $result[0]['level']]);
        self::assertSame([[[], "a\nb"]], $this->spans($result[0]));
    }

    #[Test]
    public function keysAreUniqueAndRestartPerConversion(): void
    {
        $first = $this->subject->convert('<p>a <a href="https://example.org">b</a></p><p>c</p>');
        $second = $this->subject->convert('<p>a <a href="https://example.org">b</a></p><p>c</p>');

        self::assertSame($first, $second);
        $keys = [];
        array_walk_recursive($first, static function (mixed $value, string|int $key) use (&$keys): void {
            if ($key === '_key') {
                $keys[] = $value;
            }
        });
        self::assertSame($keys, array_unique($keys));
    }

    /**
     * @param array<string, mixed> $block
     * @return list<array{mixed, mixed}> marks and text per span
     */
    private function spans(array $block): array
    {
        return array_values(array_map(static fn (array $span): array => [$span['marks'], $span['text']], $block['children']));
    }
}
