<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Markdown;

/**
 * Writes the Portable Text of the API as Markdown (CommonMark with GFM tables
 * and strikethrough): blocks with their styles, nested lists, code blocks,
 * tables, the marks strong, em, code and strike-through, and link annotations.
 * Marks Markdown has no syntax for (underline, sup, sub) keep their text.
 * Text is escaped, so it never turns into markup.
 *
 * @internal
 */
final class PortableTextMarkdown
{
    private const DECORATORS = ['code', 'strike-through', 'em', 'strong'];

    /**
     * @param array<array-key, mixed> $blocks
     * @return list<string> the Markdown blocks; consecutive list items form one block
     */
    public static function blocks(array $blocks): array
    {
        $markdown = [];
        $list = [];
        /** @var array<int, array{type: string, number: int, indent: int}> $levels */
        $levels = [];
        foreach ($blocks as $block) {
            if (!\is_array($block)) {
                continue;
            }
            $isListItem = ($block['_type'] ?? null) === 'block' && isset($block['listItem']);
            // A list of the other type at the top level is a new list.
            $otherList = $isListItem && (int)($block['level'] ?? 1) <= 1 && ($levels[1]['type'] ?? $block['listItem']) !== $block['listItem'];
            if ($list !== [] && (!$isListItem || $otherList)) {
                $markdown[] = implode("\n", $list);
                $list = [];
                $levels = [];
            }
            if ($isListItem) {
                $list[] = self::listItem($block, $levels);
                continue;
            }
            $markdown[] = match ($block['_type'] ?? null) {
                'block' => self::textBlock($block),
                'code' => self::code((string)($block['code'] ?? ''), (string)($block['language'] ?? '')),
                'table' => self::portableTextTable($block),
                default => '',
            };
        }
        if ($list !== []) {
            $markdown[] = implode("\n", $list);
        }

        return array_values(array_filter($markdown, static fn (string $block): bool => $block !== ''));
    }

    /**
     * Text with its marks and links, like the children of a block.
     *
     * @param array<array-key, mixed> $children
     * @param array<array-key, mixed> $markDefs
     */
    public static function inline(array $children, array $markDefs): string
    {
        $links = [];
        foreach ($markDefs as $markDef) {
            if (\is_array($markDef) && ($markDef['_type'] ?? null) === 'link' && isset($markDef['_key'], $markDef['href'])) {
                $links[(string)$markDef['_key']] = (string)$markDef['href'];
            }
        }

        // Spans of one link form one link, whatever marks they carry.
        $markdown = '';
        $run = [];
        $runLink = null;
        foreach ($children as $span) {
            if (!\is_array($span)) {
                continue;
            }
            $marks = array_map(strval(...), (array)($span['marks'] ?? []));
            $link = array_values(array_intersect($marks, array_keys($links)))[0] ?? null;
            if ($run !== [] && $link !== $runLink) {
                $markdown .= self::linkRun($run, $runLink !== null ? $links[$runLink] : null);
                $run = [];
            }
            $decorators = array_values(array_intersect(self::DECORATORS, $marks));
            $last = array_key_last($run);
            if ($last !== null && $run[$last]['marks'] === $decorators) {
                // Spans written alike join: touching delimiters (**a****b**) are no emphasis.
                $run[$last]['text'] .= (string)($span['text'] ?? '');
            } else {
                $run[] = ['text' => (string)($span['text'] ?? ''), 'marks' => $decorators];
            }
            $runLink = $link;
        }
        if ($run !== []) {
            $markdown .= self::linkRun($run, $runLink !== null ? $links[$runLink] : null);
        }
        // A hard line break at the start or the end of a block would show as a backslash.
        $markdown = (string)preg_replace('/^(?:\s|\\\\\n)+|(?:\s|\\\\\n)+$/u', '', $markdown);

        return self::escapeLineStarts($markdown);
    }

    /**
     * A GFM table of rows of Markdown cells. GFM needs a header row: without
     * one, the header row stays empty.
     *
     * @param array<array-key, array<array-key, string>> $rows
     */
    public static function table(array $rows, bool $headerRow): string
    {
        if ($rows === []) {
            return '';
        }
        $columns = max([1, ...array_map(\count(...), $rows)]);
        $line = static fn (array $cells): string => '| ' . implode(' | ', array_map(
            static fn (string $cell): string => str_replace(['|', "\\\n", "\n"], ['\\|', ' ', ' '], $cell),
            array_pad(array_values($cells), $columns, ''),
        )) . ' |';
        $header = $headerRow ? array_shift($rows) : [];

        return implode("\n", [
            $line($header),
            '|' . str_repeat(' --- |', $columns),
            ...array_map($line, $rows),
        ]);
    }

    /**
     * Plain text with every character that Markdown would read as markup escaped.
     */
    public static function escape(string $text): string
    {
        return self::escapeLineStarts(self::escapeInline($text));
    }

    /**
     * @param array<string, mixed> $block
     */
    private static function textBlock(array $block): string
    {
        $text = self::inline((array)($block['children'] ?? []), (array)($block['markDefs'] ?? []));
        if (trim($text) === '') {
            return '';
        }

        return match ($block['style'] ?? 'normal') {
            'h1', 'h2', 'h3', 'h4', 'h5', 'h6' => str_repeat('#', (int)substr((string)$block['style'], 1)) . ' ' . self::singleLine($text),
            'blockquote' => '> ' . str_replace("\n", "\n> ", $text),
            default => $text,
        };
    }

    /**
     * A list item at its level. Nested items are indented by the content
     * offset of their parent item, so every marker width nests.
     *
     * @param array<string, mixed> $block
     * @param array<int, array{type: string, number: int, indent: int}> $levels the open list levels
     */
    private static function listItem(array $block, array &$levels): string
    {
        $level = max(1, (int)($block['level'] ?? 1));
        $type = (string)$block['listItem'];
        $levels = array_filter($levels, static fn (int $open): bool => $open <= $level, ARRAY_FILTER_USE_KEY);
        $parents = array_filter($levels, static fn (int $open): bool => $open < $level, ARRAY_FILTER_USE_KEY);
        $indent = $parents === [] ? 0 : $parents[max(array_keys($parents))]['indent'];
        $number = isset($levels[$level]) && $levels[$level]['type'] === $type ? $levels[$level]['number'] + 1 : 1;
        $marker = $type === 'number' ? $number . '. ' : '- ';
        $levels[$level] = ['type' => $type, 'number' => $number, 'indent' => $indent + \strlen($marker)];

        $text = self::inline((array)($block['children'] ?? []), (array)($block['markDefs'] ?? []));

        return str_repeat(' ', $indent) . $marker . str_replace("\n", "\n" . str_repeat(' ', $indent + \strlen($marker)), $text);
    }

    /**
     * A fenced code block; the fence is longer than any run of backticks in the code.
     */
    private static function code(string $code, string $language): string
    {
        $fence = str_repeat('`', max(3, self::longestBacktickRun($code) + 1));

        return $fence . preg_replace('/[\s`]+/', '', $language) . "\n" . rtrim($code, "\n") . "\n" . $fence;
    }

    /**
     * A cell spanning columns or rows keeps its text in its first column of its
     * first row; the columns it covers stay empty, so every cell stays in its column.
     *
     * @param array<string, mixed> $table
     */
    private static function portableTextTable(array $table): string
    {
        $rows = [];
        /** @var array<int, int> $spannedRows the rows each column is still covered by a cell above */
        $spannedRows = [];
        foreach ((array)($table['rows'] ?? []) as $row) {
            $cells = [];
            foreach ((array)($row['cells'] ?? []) as $cell) {
                while (($spannedRows[\count($cells)] ?? 0) > 0) {
                    $spannedRows[\count($cells)]--;
                    $cells[] = '';
                }
                $rowSpan = max(1, (int)($cell['rowSpan'] ?? 1));
                for ($column = 0; $column < max(1, (int)($cell['colSpan'] ?? 1)); $column++) {
                    if ($rowSpan > 1) {
                        $spannedRows[\count($cells)] = $rowSpan - 1;
                    }
                    $cells[] = $column === 0 ? self::inline((array)($cell['children'] ?? []), (array)($cell['markDefs'] ?? [])) : '';
                }
            }
            foreach ($spannedRows as $column => $left) {
                if ($column >= \count($cells) && $left > 0) {
                    $spannedRows[$column]--;
                }
            }
            $rows[] = $cells;
        }
        // A first row of header cells is the header row, in a thead or not.
        $firstRow = (array)($table['rows'][0] ?? []);
        $firstCells = (array)($firstRow['cells'] ?? []);
        $headerRow = (bool)($firstRow['header'] ?? false)
            || ($firstCells !== [] && array_filter($firstCells, static fn (mixed $cell): bool => !(bool)(((array)$cell)['header'] ?? false)) === []);
        $caption = isset($table['caption']) ? self::inline((array)($table['caption']['children'] ?? []), (array)($table['caption']['markDefs'] ?? [])) : '';

        return implode("\n\n", array_filter([$caption, self::table($rows, $headerRow)], static fn (string $part): bool => $part !== ''));
    }

    /**
     * @param list<array{text: string, marks: array<string>}> $spans
     */
    private static function linkRun(array $spans, ?string $href): string
    {
        $markdown = implode('', array_map(self::span(...), $spans));
        if ($href === null || trim($markdown) === '') {
            return $markdown;
        }

        return '[' . $markdown . '](' . self::url($href) . ')';
    }

    /**
     * A span with its decorators. Leading and trailing whitespace stays outside
     * of the delimiters, or CommonMark would not read them as emphasis.
     *
     * @param array{text: string, marks: array<string>} $span
     */
    private static function span(array $span): string
    {
        preg_match('/^(\s*)(.*?)(\s*)$/su', $span['text'], $parts);
        [, $before, $text, $after] = $parts + ['', '', '', ''];
        if ($text === '') {
            return self::whitespace($span['text']);
        }

        $marks = $span['marks'];
        $markdown = \in_array('code', $marks, true) ? self::codeSpan($text) : self::escapeInline($text);
        foreach (['strike-through' => '~~', 'em' => '*', 'strong' => '**'] as $mark => $delimiter) {
            if (\in_array($mark, $marks, true)) {
                $markdown = $delimiter . $markdown . $delimiter;
            }
        }

        return self::whitespace($before) . $markdown . self::whitespace($after);
    }

    private static function codeSpan(string $code): string
    {
        $code = str_replace("\n", ' ', $code);
        $fence = str_repeat('`', self::longestBacktickRun($code) + 1);
        $padding = str_starts_with($code, '`') || str_ends_with($code, '`') ? ' ' : '';

        return $fence . $padding . $code . $padding . $fence;
    }

    private static function longestBacktickRun(string $text): int
    {
        preg_match_all('/`+/', $text, $runs);

        return max([0, ...array_map(\strlen(...), $runs[0])]);
    }

    /**
     * A line break of the text is a hard line break in Markdown.
     */
    private static function whitespace(string $whitespace): string
    {
        return str_replace("\n", "\\\n", $whitespace);
    }

    private static function escapeInline(string $text): string
    {
        $escaped = (string)preg_replace('/[\\\\`*_\[\]<>~]|&(?=#?[A-Za-z0-9]+;)/', '\\\\$0', $text);

        return (string)preg_replace('/\r\n?|\n/', "\\\\\n", $escaped);
    }

    /**
     * Escapes what would start a heading, a block quote, a list or a thematic
     * break at the start of a line.
     */
    private static function escapeLineStarts(string $markdown): string
    {
        return (string)preg_replace(['/^([ \t]*)([#>+=-])/m', '/^([ \t]*\d+)([.)])/m'], ['$1\\\\$2', '$1\\\\$2'], $markdown);
    }

    private static function singleLine(string $markdown): string
    {
        return trim(str_replace(["\\\n", "\n"], ' ', $markdown));
    }

    /**
     * A link destination: spaces and parentheses would end it.
     */
    public static function url(string $url): string
    {
        return str_replace([' ', '(', ')'], ['%20', '%28', '%29'], $url);
    }
}
