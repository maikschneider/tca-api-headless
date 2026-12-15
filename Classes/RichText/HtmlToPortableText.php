<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\RichText;

/**
 * Converts RTE HTML into Portable Text.
 *
 * Blocks: p (normal), h1-h6, ul/ol items (bullet/number, nested lists raise
 * the level); paragraphs and lists inside a blockquote get the style blockquote.
 * A pre around a single code element becomes a code block with its text and
 * the language of its language-* class. A table becomes a table block of rows
 * and cells, with the caption of the table or of a figure around it.
 * Container elements such as div are unwrapped, inline content outside a
 * block becomes a normal block. Decorators: strong/b, em/i, u (underline),
 * s/strike/del (strike-through), sup, sub, code. Links become link
 * annotations with href, target and title (null when not set); br becomes a
 * line break. Script and style elements are dropped, any other tag is
 * unwrapped to its text, so the result never contains markup. Limited to a
 * list of tags, the others keep only their text: a block element as a
 * paragraph, an inline element without mark or annotation.
 * Keys are deterministic per call.
 *
 * @see https://www.portabletext.org/specification/
 *
 * @internal
 */
final class HtmlToPortableText
{
    private const BLOCK_STYLES = [
        'h1' => 'h1',
        'h2' => 'h2',
        'h3' => 'h3',
        'h4' => 'h4',
        'h5' => 'h5',
        'h6' => 'h6',
    ];

    private const CONTAINERS = ['p', 'blockquote', 'div', 'section', 'article', 'header', 'footer', 'main', 'aside', 'figure', 'li', 'ul', 'ol', 'table', 'caption', 'thead', 'tbody', 'tfoot', 'tr', 'td', 'th', 'dl', 'dt', 'dd', 'pre', 'hr', 'address', 'figcaption', 'nav'];

    private const DECORATORS = [
        'strong' => 'strong',
        'b' => 'strong',
        'em' => 'em',
        'i' => 'em',
        'u' => 'underline',
        's' => 'strike-through',
        'strike' => 'strike-through',
        'del' => 'strike-through',
        'sup' => 'sup',
        'sub' => 'sub',
        'code' => 'code',
    ];

    private int $keyCounter = 0;

    /** @var (\Closure(string): ?string)|null */
    private ?\Closure $resolveHref = null;

    /** @var list<string>|null */
    private ?array $tags = null;

    /**
     * @param (\Closure(string): ?string)|null $resolveHref maps a link's href to the
     *        href to output; a link it maps to null keeps its text without annotation
     * @param list<string>|null $tags the tags to convert, in lower case; null for all
     * @return list<array<string, mixed>>
     */
    public function convert(string $html, ?\Closure $resolveHref = null, ?array $tags = null): array
    {
        $this->keyCounter = 0;
        $this->resolveHref = $resolveHref;
        $this->tags = $tags;
        if (trim($html) === '') {
            return [];
        }

        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementsByTagName('div')->item(0);

        return $root === null ? [] : $this->blocks($root, 1);
    }

    /**
     * Blocks of a container: block elements become blocks, runs of inline
     * content between them become paragraphs.
     *
     * @param string $paragraphStyle style of paragraphs, list items and loose inline content
     * @return list<array<string, mixed>>
     */
    private function blocks(\DOMNode $container, int $listLevel, string $paragraphStyle = 'normal'): array
    {
        $blocks = [];
        $inline = [];
        foreach ($container->childNodes as $node) {
            $tag = $node instanceof \DOMElement ? strtolower($node->tagName) : null;
            if ($tag === null || !self::isBlock($tag)) {
                $inline[] = $node;
                continue;
            }

            $blocks = [
                ...$blocks,
                ...$this->textBlock($inline, $paragraphStyle),
                ...$this->blockElement($node, $tag, $listLevel, $paragraphStyle),
            ];
            $inline = [];
        }

        return [...$blocks, ...$this->textBlock($inline, $paragraphStyle)];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function blockElement(\DOMElement $element, string $tag, int $listLevel, string $paragraphStyle): array
    {
        return match ($this->converts($tag) ? $tag : null) {
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => $this->textBlock(iterator_to_array($element->childNodes, false), self::BLOCK_STYLES[$tag]),
            'p' => $this->textBlock(iterator_to_array($element->childNodes, false), $paragraphStyle),
            'pre' => $this->codeBlock($element) ?? $this->textBlock(iterator_to_array($element->childNodes, false), $paragraphStyle, true),
            'blockquote' => $this->blocks($element, $listLevel, 'blockquote'),
            'ul', 'ol' => $this->listItems($element, $tag === 'ol' ? 'number' : 'bullet', $listLevel, $paragraphStyle),
            'table' => $this->table($element),
            'figure' => $this->tableFigure($element) ?? $this->blocks($element, $listLevel, $paragraphStyle),
            default => $this->blocks($element, $listLevel, $paragraphStyle),
        };
    }

    /**
     * A figure that holds one table and at most a figcaption (CKEditor's
     * table) becomes the table with the figcaption as its caption.
     *
     * @return list<array<string, mixed>>|null null when the figure is no table
     */
    private function tableFigure(\DOMElement $figure): ?array
    {
        if (!$this->converts('table')) {
            return null;
        }

        $table = $caption = null;
        foreach ($figure->childNodes as $node) {
            $tag = $node instanceof \DOMElement ? strtolower($node->tagName) : null;
            if ($tag === 'table' && $table === null) {
                $table = $node;
            } elseif ($tag === 'figcaption' && $caption === null) {
                $caption = $node;
            } elseif (!$node instanceof \DOMText || trim($node->textContent) !== '') {
                return null;
            }
        }
        if (!$table instanceof \DOMElement) {
            return null;
        }

        $rows = $this->table($table, $caption);

        return $rows !== [] ? $rows : null;
    }

    /**
     * Rows of thead, tbody, tfoot or the table itself in document order; a row
     * of thead is a header row, a th a header cell. Cells keep their text with
     * marks and links, block content in a cell becomes a line of its own.
     * Attributes other than colspan and rowspan are dropped.
     *
     * @return list<array<string, mixed>> none when the table has no row
     */
    private function table(\DOMElement $table, ?\DOMElement $figcaption = null): array
    {
        $key = $this->nextKey();
        $caption = null;
        // Row groups as [header, rows]; rows directly in the table form one like in a browser.
        $groups = [];
        $looseRows = [];
        foreach ($table->childNodes as $node) {
            $tag = $node instanceof \DOMElement ? strtolower($node->tagName) : null;
            if ($tag === 'caption') {
                $caption ??= $node;
            } elseif ($tag === 'tr') {
                $looseRows[] = $node;
            } elseif ($tag === 'thead' || $tag === 'tbody' || $tag === 'tfoot') {
                $groups[] = [false, $looseRows];
                $looseRows = [];
                $groups[] = [$tag === 'thead', array_values(array_filter(
                    iterator_to_array($node->childNodes, false),
                    static fn (\DOMNode $row): bool => $row instanceof \DOMElement && strtolower($row->tagName) === 'tr',
                ))];
            }
        }
        $groups[] = [false, $looseRows];

        $rows = [];
        foreach ($groups as [$header, $groupRows]) {
            foreach ($groupRows as $index => $row) {
                $rows[] = $this->tableRow($row, $header, \count($groupRows) - $index);
            }
        }
        if ($rows === []) {
            return [];
        }

        $captionElement = $caption ?? $figcaption;
        $caption = $this->inlineContent($captionElement !== null ? iterator_to_array($captionElement->childNodes, false) : []);

        return [[
            '_type' => 'table',
            '_key' => $key,
            ...($caption['children'] !== [] ? ['caption' => $caption] : []),
            'rows' => $rows,
        ]];
    }

    /**
     * @param int $rowsLeft the rows from this one to the end of its row group, which ends a row span
     * @return array{_key: string, header: bool, cells: list<array<string, mixed>>}
     */
    private function tableRow(\DOMElement $row, bool $header, int $rowsLeft): array
    {
        $key = $this->nextKey();
        $cells = [];
        foreach ($row->childNodes as $cell) {
            $tag = $cell instanceof \DOMElement ? strtolower($cell->tagName) : null;
            if ($tag !== 'td' && $tag !== 'th') {
                continue;
            }
            $cells[] = [
                '_key' => $this->nextKey(),
                'header' => $tag === 'th',
                'colSpan' => self::span($cell, 'colspan', 1, 1000),
                'rowSpan' => self::span($cell, 'rowspan', $rowsLeft, min($rowsLeft, 65534)),
                ...$this->inlineContent(iterator_to_array($cell->childNodes, false)),
            ];
        }

        return ['_key' => $key, 'header' => $header, 'cells' => $cells];
    }

    /**
     * The colspan or rowspan of a cell, read from its leading digits like a
     * browser does: 1 without digits, $zero for 0, at most $maximum.
     */
    private static function span(\DOMElement $cell, string $attribute, int $zero, int $maximum): int
    {
        if (preg_match('/^[\t\n\f\r ]*\+?(\d+)/', $cell->getAttribute($attribute), $match) !== 1) {
            return 1;
        }
        $value = (int)$match[1];

        return min($value === 0 ? $zero : $value, $maximum);
    }

    /**
     * A pre that holds one code element and nothing else (CKEditor's code
     * block) becomes a code block: the text as is apart from trailing
     * whitespace, and the language of a language-* class of the code element.
     *
     * @return list<array<string, mixed>>|null null when the pre is no code block
     */
    private function codeBlock(\DOMElement $pre): ?array
    {
        $code = null;
        foreach ($pre->childNodes as $node) {
            if ($code === null && $node instanceof \DOMElement && strtolower($node->tagName) === 'code') {
                $code = $node;
            } elseif (!$node instanceof \DOMText || trim($node->textContent) !== '') {
                return null;
            }
        }
        if ($code === null || !$this->converts('code')) {
            return null;
        }

        $text = rtrim(str_replace(["\r\n", "\r"], "\n", self::codeText($code)));
        if ($text === '') {
            return [];
        }
        $language = preg_match('/(?:^|\s)language-(\S+)/', $code->getAttribute('class'), $match) === 1 ? $match[1] : null;

        return [[
            '_type' => 'code',
            '_key' => $this->nextKey(),
            ...($language !== null ? ['language' => $language] : []),
            'code' => $text,
        ]];
    }

    private static function codeText(\DOMNode $node): string
    {
        if ($node instanceof \DOMText) {
            return $node->textContent;
        }
        $tag = $node instanceof \DOMElement ? strtolower($node->tagName) : null;
        if ($tag === null || \in_array($tag, ['script', 'style', 'template'], true)) {
            return '';
        }
        if ($tag === 'br') {
            return "\n";
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::codeText($child);
        }

        return $text;
    }

    /**
     * Each li becomes one block; paragraphs inside an item are separated by a
     * line break. A nested list follows with a higher level, and a code block
     * or table as a block of its own, in document order: content after them
     * continues as another item of the outer level.
     *
     * @return list<array<string, mixed>>
     */
    private function listItems(\DOMElement $list, string $listItem, int $level, string $paragraphStyle): array
    {
        $blocks = [];
        foreach ($list->childNodes as $item) {
            if (!$item instanceof \DOMElement || strtolower($item->tagName) !== 'li') {
                continue;
            }

            $inline = [];
            foreach ($item->childNodes as $node) {
                $nested = null;
                if ($node instanceof \DOMElement && $this->converts($tag = strtolower($node->tagName))) {
                    $nested = match ($tag) {
                        'ul', 'ol' => $this->listItems($node, $tag === 'ol' ? 'number' : 'bullet', $level + 1, $paragraphStyle),
                        'pre' => $this->codeBlock($node),
                        'table' => $this->table($node),
                        'figure' => $this->tableFigure($node),
                        default => null,
                    };
                }
                if ($nested === null) {
                    $inline[] = $node;
                    continue;
                }

                $blocks = [
                    ...$blocks,
                    ...$this->listItem($inline, $listItem, $level, $paragraphStyle),
                    ...$nested,
                ];
                $inline = [];
            }
            $blocks = [...$blocks, ...$this->listItem($inline, $listItem, $level, $paragraphStyle)];
        }

        return $blocks;
    }

    /**
     * @param list<\DOMNode> $nodes
     * @return list<array<string, mixed>>
     */
    private function listItem(array $nodes, string $listItem, int $level, string $paragraphStyle): array
    {
        return array_map(
            static fn (array $block): array => [...$block, 'listItem' => $listItem, 'level' => $level],
            $this->textBlock($nodes, $paragraphStyle),
        );
    }

    private static function attribute(\DOMElement $element, string $name): ?string
    {
        $value = trim($element->getAttribute($name));

        return $value !== '' ? $value : null;
    }

    private function converts(string $tag): bool
    {
        return $this->tags === null || \in_array($tag, $this->tags, true);
    }

    private static function isBlock(string $tag): bool
    {
        return isset(self::BLOCK_STYLES[$tag]) || \in_array($tag, self::CONTAINERS, true);
    }

    /**
     * One block from inline nodes; none when they hold no text.
     *
     * @param list<\DOMNode> $nodes
     * @return list<array<string, mixed>>
     */
    private function textBlock(array $nodes, string $style, bool $preformatted = false): array
    {
        [$markDefs, $spans] = $this->inline($nodes, $preformatted);
        if ($spans === []) {
            return [];
        }

        $key = $this->nextKey();

        return [[
            '_type' => 'block',
            '_key' => $key,
            'style' => $style,
            'markDefs' => $markDefs,
            'children' => $this->children($spans),
        ]];
    }

    /**
     * The markDefs and children of inline nodes, like those of a block.
     *
     * @param list<\DOMNode> $nodes
     * @return array{markDefs: list<array<string, mixed>>, children: list<array<string, mixed>>}
     */
    private function inlineContent(array $nodes): array
    {
        [$markDefs, $spans] = $this->inline($nodes);

        return ['markDefs' => $markDefs, 'children' => $this->children($spans)];
    }

    /**
     * @param list<\DOMNode> $nodes
     * @return array{list<array{_key: string, _type: string, href: string, target: ?string, title: ?string}>, list<array{marks: list<string>, text: string, pre: bool, break?: bool}>}
     */
    private function inline(array $nodes, bool $preformatted = false): array
    {
        $markDefs = [];
        $spans = [];
        foreach ($nodes as $node) {
            $spans = [...$spans, ...$this->spans($node, [], $markDefs, $preformatted)];
        }

        return [$markDefs, $this->trimmed($spans)];
    }

    /**
     * @param list<array{marks: list<string>, text: string, pre: bool, break?: bool}> $spans
     * @return list<array{_type: string, _key: string, marks: list<string>, text: string}>
     */
    private function children(array $spans): array
    {
        return array_map(
            fn (array $span): array => ['_type' => 'span', '_key' => $this->nextKey(), 'marks' => $span['marks'], 'text' => $span['text']],
            $spans,
        );
    }

    /**
     * @param list<string> $marks
     * @param list<array{_key: string, _type: string, href: string, target: ?string, title: ?string}> $markDefs
     * @param bool $preformatted inside pre: whitespace is kept as is
     * @return list<array{marks: list<string>, text: string, pre: bool, break?: bool}>
     */
    private function spans(\DOMNode $node, array $marks, array &$markDefs, bool $preformatted = false): array
    {
        if ($node instanceof \DOMText) {
            $text = $preformatted
                ? str_replace(["\r\n", "\r"], "\n", $node->textContent)
                : preg_replace('/[ \t\r\n]+/', ' ', $node->textContent) ?? '';

            return $text === '' ? [] : [['marks' => $marks, 'text' => $text, 'pre' => $preformatted]];
        }

        if (!$node instanceof \DOMElement) {
            return [];
        }

        $tag = strtolower($node->tagName);
        if (\in_array($tag, ['script', 'style', 'template'], true)) {
            return [];
        }
        if ($tag === 'br') {
            return [['marks' => $marks, 'text' => $this->converts($tag) ? "\n" : ' ', 'pre' => $preformatted]];
        }
        if (!$this->converts($tag)) {
            $tag = self::isBlock($tag) ? 'div' : 'span';
        }

        if (isset(self::DECORATORS[$tag]) && !\in_array(self::DECORATORS[$tag], $marks, true)) {
            $marks[] = self::DECORATORS[$tag];
        } elseif ($tag === 'a') {
            $href = $node->getAttribute('href');
            $href = $this->resolveHref !== null ? ($this->resolveHref)($href) : $href;
            if ($href !== null && $href !== '') {
                $key = $this->nextKey();
                $markDefs[] = [
                    '_key' => $key,
                    '_type' => 'link',
                    'href' => $href,
                    'target' => self::attribute($node, 'target'),
                    'title' => self::attribute($node, 'title'),
                ];
                $marks[] = $key;
            }
        }

        // A block element inside inline content (a paragraph in a list item) is a line of its own.
        $break = ['marks' => $marks, 'text' => "\n", 'pre' => false, 'break' => true];
        $spans = [];
        foreach ($node->childNodes as $child) {
            $spans = [...$spans, ...$this->spans($child, $marks, $markDefs, $preformatted || $tag === 'pre')];
        }

        return self::isBlock($tag) ? [$break, ...$spans, $break] : $spans;
    }

    /**
     * Drops the whitespace HTML doesn't render at the start and end of a block
     * and merges neighbouring spans with the same marks. Preformatted text keeps
     * its whitespace apart from trailing whitespace at the end of the block.
     *
     * @param list<array{marks: list<string>, text: string, pre: bool, break?: bool}> $spans
     * @return list<array{marks: list<string>, text: string, pre: bool, break?: bool}>
     */
    private function trimmed(array $spans): array
    {
        $merged = [];
        $atLineStart = true;
        foreach ($spans as $span) {
            if (($span['break'] ?? false) && $atLineStart) {
                continue;
            }
            if ($span['pre']) {
                // HTML ignores a line break right after the opening pre tag.
                $span['text'] = $merged === [] ? (preg_replace('/^\n/', '', $span['text']) ?? '') : $span['text'];
            } elseif ($merged === []) {
                $span['text'] = ltrim($span['text'], " \n");
            } elseif ($atLineStart || str_ends_with($merged[array_key_last($merged)]['text'], ' ')) {
                $span['text'] = ltrim($span['text'], ' ');
            }
            if ($span['text'] === '') {
                continue;
            }
            $previous = array_key_last($merged);
            if ($previous !== null && !$span['pre'] && !$merged[$previous]['pre'] && str_starts_with($span['text'], "\n")) {
                $merged[$previous]['text'] = rtrim($merged[$previous]['text'], ' ');
            }
            $atLineStart = str_ends_with($span['text'], "\n");

            $last = array_key_last($merged);
            if ($last !== null && $merged[$last]['marks'] === $span['marks'] && $merged[$last]['pre'] === $span['pre']) {
                $merged[$last]['text'] .= $span['text'];
            } else {
                $merged[] = $span;
            }
        }

        while ($merged !== []) {
            $last = array_key_last($merged);
            $merged[$last]['text'] = rtrim($merged[$last]['text'], " \n");
            if ($merged[$last]['text'] !== '') {
                break;
            }
            array_pop($merged);
        }

        return trim(implode('', array_column($merged, 'text'))) === '' ? [] : $merged;
    }

    private function nextKey(): string
    {
        return 'k' . $this->keyCounter++;
    }
}
