<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Markdown;

use MaikSchneider\TcaApiHeadless\Markdown\PageMarkdown;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class PageMarkdownTest extends UnitTestCase
{
    #[Test]
    public function menusListTheirPagesWithSubpagesSectionsAndAbstracts(): void
    {
        $page = ['title' => 'Menus', 'regions' => ['main' => [
            ['CType' => 'menu_sitemap', 'header' => 'Sitemap', 'menu' => [
                ['title' => 'About', 'nav_title' => 'About us', 'url' => 'https://example.org/about', 'children' => [
                    ['title' => 'Team', 'nav_title' => '', 'url' => 'https://example.org/about/team', 'children' => []],
                ]],
            ]],
            ['CType' => 'menu_section_pages', 'header' => 'Sections', 'menu' => [
                ['title' => 'Products', 'nav_title' => '', 'url' => 'https://example.org/products', 'sections' => [
                    ['uid' => 12, 'CType' => 'text', 'header' => 'Bikes'],
                    ['uid' => 13, 'CType' => 'text', 'header' => ''],
                ]],
            ]],
            ['CType' => 'menu_abstract', 'header' => 'Abstracts', 'menu' => [
                ['title' => 'News', 'nav_title' => '', 'url' => 'https://example.org/news', 'abstract' => "What's\nnew"],
            ]],
            ['CType' => 'menu_categorized_content', 'header' => 'Content', 'header_layout' => 5, 'menu' => [
                ['uid' => 7, 'CType' => 'text', 'header' => 'A [text]', 'url' => 'https://example.org/page'],
            ]],
        ]]];

        self::assertSame(<<<'MARKDOWN'
            # Menus

            ## Sitemap

            - [About us](https://example.org/about)
              - [Team](https://example.org/about/team)

            ## Sections

            - [Products](https://example.org/products)
              - [Bikes](https://example.org/products#c12)

            ## Abstracts

            - [News](https://example.org/news): What's new

            ##### Content

            - [A \[text\]](https://example.org/page)

            MARKDOWN, PageMarkdown::render($page, 'https://example.org'));
    }

    #[Test]
    public function aSummaryKeepsItsLineBreaksInsideTheQuote(): void
    {
        self::assertSame("> First line\\\n> second line\\\n> third line\n", PageMarkdown::render(['description' => "First line\r\nsecond line\rthird line"], ''));
    }
}
