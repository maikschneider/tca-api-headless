<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Markdown;

use MaikSchneider\TcaApiHeadless\Markdown\PortableTextMarkdown;
use MaikSchneider\TcaApiHeadless\RichText\HtmlToPortableText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PortableTextMarkdownTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function richText(): iterable
    {
        yield 'headings and a block quote' => [
            '<h1>One</h1><h6>Six</h6><blockquote><p>First</p><p>Second<br>line</p></blockquote>',
            "# One\n\n###### Six\n\n> First\n\n> Second\\\n> line",
        ];
        yield 'nested lists indent by the width of the parent marker' => [
            '<ol><li>A<ol><li>B<ul><li>C</li></ul></li></ol></li><li>D</li></ol>',
            "1. A\n   1. B\n      - C\n2. D",
        ];
        yield 'lists of another type are separate lists' => [
            '<ul><li>A</li></ul><ol><li>B</li></ol><ul><li>C</li></ul>',
            "- A\n\n1. B\n\n- C",
        ];
        yield 'a line break in a list item continues the item' => [
            '<ul><li>A<br>B</li></ul>',
            "- A\\\n  B",
        ];
        yield 'marks keep surrounding whitespace outside their delimiters' => [
            '<p>a<strong> bold </strong>b<em>i</em><u>under</u><sup>2</sup></p>',
            'a **bold** b*i*under2',
        ];
        yield 'the spans of one link form one link' => [
            '<p><a href="https://example.org/a b(c)">one <em>two</em></a> <a href="https://example.org/x">three</a></p>',
            '[one *two*](https://example.org/a%20b%28c%29) [three](https://example.org/x)',
        ];
        yield 'code spans and blocks outgrow the backticks of their code' => [
            '<p><code>a``b</code> <code>`c</code></p><pre><code>```</code></pre>',
            "```a``b``` `` `c ``\n\n````\n```\n````",
        ];
        yield 'text never turns into markup' => [
            '<p># a</p><p>1. b</p><p>- c</p><p>+ d</p><p>*e* _f_ [g](h) &lt;i&gt; ~j~ \k</p>',
            "\\# a\n\n1\\. b\n\n\\- c\n\n\\+ d\n\n\\*e\\* \\_f\\_ \\[g\\](h) \\<i\\> \\~j\\~ \\\\k",
        ];
        yield 'spans written alike form one emphasis' => [
            '<p><strong>a<u>b</u></strong> <em>c</em><em><sup>d</sup></em></p>',
            '**ab** *cd*',
        ];
        yield 'entities stay text' => [
            '<p>&amp;copy; &amp;#65; Tom &amp; Jerry</p>',
            '\\&copy; \\&#65; Tom & Jerry',
        ];
        yield 'a line break at the start or the end of a block is dropped' => [
            '<p><br>Text<br></p>',
            'Text',
        ];
        yield 'empty blocks are left out' => [
            '<p> </p><h2></h2><p>Text</p>',
            'Text',
        ];
        yield 'a table without a header row gets an empty one' => [
            '<table><tr><td colspan="2">Wide</td></tr><tr><td>A</td><td>B | C</td><td>D</td></tr></table>',
            "|  |  |  |\n| --- | --- | --- |\n| Wide |  |  |\n| A | B \\| C | D |",
        ];
        yield 'cells spanning rows keep the cells below in their columns' => [
            '<table><tr><th>A</th><th>B</th><th>C</th></tr><tr><td rowspan="2">1</td><td>2</td><td rowspan="3">3</td></tr><tr><td>4</td></tr><tr><td colspan="2" rowspan="2">5</td></tr><tr></tr><tr><td>6</td><td>7</td><td>8</td></tr></table>',
            "| A | B | C |\n| --- | --- | --- |\n| 1 | 2 | 3 |\n|  | 4 |  |\n| 5 |  |  |\n|  |  |  |\n| 6 | 7 | 8 |",
        ];
    }

    #[Test]
    #[DataProvider('richText')]
    public function richTextIsWrittenAsMarkdown(string $html, string $markdown): void
    {
        self::assertSame($markdown, implode("\n\n", PortableTextMarkdown::blocks((new HtmlToPortableText())->convert($html))));
    }
}
