<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Markdown;

use MaikSchneider\TcaApiHeadless\RichText\HtmlToPortableText;

/**
 * Writes a composed page of headless_pages as one Markdown document: the
 * title as heading, its description (else its abstract) as block quote, then
 * the content of its regions in their order.
 *
 * A content element is written from its fields, whatever its type: the header
 * at the level of its header_layout (0 like 2; 100 hides it and the
 * subheader), the subheader, the bodytext (Portable Text, a bullet or
 * definition list, a table, or a string as its text), its images as images
 * and other files as links, the records of a shortcut and the regions of a
 * container in order, and the items of a menu as a list of links.
 *
 * @internal
 */
final class PageMarkdown
{
    private const HIDDEN_HEADER = 100;

    /**
     * @param array<string, mixed> $page a headless_pages show response, decoded as arrays
     * @param string $origin scheme and host to complete root-relative file URLs with
     */
    public static function render(array $page, string $origin): string
    {
        $blocks = [];
        $title = self::line((string)($page['title'] ?? ''));
        if ($title !== '') {
            $blocks[] = '# ' . $title;
        }
        $summary = self::summary($page);
        if ($summary !== '') {
            $blocks[] = self::quote($summary);
        }
        foreach ((array)($page['regions'] ?? []) as $elements) {
            array_push($blocks, ...self::elements((array)$elements, $origin));
        }

        return implode("\n\n", $blocks) . "\n";
    }

    /**
     * @param array<array-key, mixed> $elements
     * @return list<string>
     */
    private static function elements(array $elements, string $origin): array
    {
        $blocks = [];
        foreach ($elements as $element) {
            if (\is_array($element)) {
                array_push($blocks, ...self::element($element, $origin));
            }
        }

        return $blocks;
    }

    /**
     * @param array<string, mixed> $element
     * @return list<string>
     */
    private static function element(array $element, string $origin): array
    {
        $hiddenHeader = (int)($element['header_layout'] ?? 0) === self::HIDDEN_HEADER;
        $blocks = $hiddenHeader ? [] : [self::header($element), self::line((string)($element['subheader'] ?? ''))];
        $bodytext = $element['bodytext'] ?? null;
        if (\is_string($bodytext)) {
            // A string is entered as markup (html) or text: only its text is written.
            array_push($blocks, ...PortableTextMarkdown::blocks((new HtmlToPortableText())->convert($bodytext, null, [])));
        } elseif (\is_array($bodytext)) {
            array_push($blocks, ...self::bodytext($bodytext, $element));
        }
        foreach (['image', 'assets', 'media'] as $files) {
            foreach ((array)($element[$files] ?? []) as $file) {
                $blocks[] = \is_array($file) ? self::file($file, $origin) : '';
            }
        }
        array_push($blocks, ...self::elements((array)($element['records'] ?? []), $origin));
        foreach ((array)($element['regions'] ?? []) as $elements) {
            array_push($blocks, ...self::elements((array)$elements, $origin));
        }
        $menu = self::menu((array)($element['menu'] ?? []), 0);
        if ($menu !== []) {
            $blocks[] = implode("\n", $menu);
        }

        return array_values(array_filter($blocks, static fn (string $block): bool => $block !== ''));
    }

    /**
     * @param array<string, mixed> $element
     */
    private static function header(array $element): string
    {
        $header = self::line((string)($element['header'] ?? ''));
        $layout = (int)($element['header_layout'] ?? 0);
        if ($header === '') {
            return '';
        }
        $link = $element['header_link']['href'] ?? null;
        if (\is_string($link) && $link !== '') {
            $header = '[' . $header . '](' . PortableTextMarkdown::url($link) . ')';
        }

        return str_repeat('#', $layout === 0 ? 2 : min(6, $layout)) . ' ' . $header;
    }

    /**
     * The structured bodytext of the built-in types: a table (head, body,
     * foot), a bullet or definition list, or Portable Text.
     *
     * @param array<array-key, mixed> $bodytext
     * @param array<string, mixed> $element
     * @return list<string>
     */
    private static function bodytext(array $bodytext, array $element): array
    {
        if (isset($bodytext['body'])) {
            $cells = static fn (mixed $row): array => array_map(static fn (mixed $cell): string => PortableTextMarkdown::escape((string)$cell), (array)$row);
            $head = (array)($bodytext['head'] ?? []);
            $foot = (array)($bodytext['foot'] ?? []);
            $rows = array_map($cells, [...($head !== [] ? [$head] : []), ...(array)$bodytext['body'], ...($foot !== [] ? [$foot] : [])]);

            return [self::line((string)($element['table_caption'] ?? '')), PortableTextMarkdown::table($rows, $head !== [])];
        }

        $first = reset($bodytext);
        if (\is_array($first) && isset($first['_type'])) {
            return PortableTextMarkdown::blocks($bodytext);
        }

        $numbered = (int)($element['bullets_type'] ?? 0) === 1;
        $items = [];
        foreach (array_values($bodytext) as $index => $item) {
            $text = \is_array($item)
                ? implode(': ', array_filter([self::strong(self::line((string)($item['term'] ?? ''))), self::line((string)($item['definition'] ?? ''))]))
                : self::line((string)$item);
            $items[] = ($numbered ? ($index + 1) . '. ' : '- ') . $text;
        }

        return [implode("\n", $items)];
    }

    /**
     * An image as image, any other file as link with its title, else its name.
     *
     * @param array<string, mixed> $file
     */
    private static function file(array $file, string $origin): string
    {
        $url = $file['publicUrl'] ?? null;
        if (!\is_string($url) || $url === '') {
            return '';
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            $url = $origin . $url;
        }
        $metadata = (array)($file['metadata'] ?? []);
        if (str_starts_with((string)($file['mimeType'] ?? ''), 'image/')) {
            return '![' . self::line((string)($metadata['alternative'] ?? '')) . '](' . PortableTextMarkdown::url($url) . ')';
        }
        $title = self::line((string)($metadata['title'] ?? '')) ?: self::line((string)($file['name'] ?? ''));

        return '[' . $title . '](' . PortableTextMarkdown::url($url) . ')';
    }

    /**
     * The items of a menu as nested list of links: pages with their subpages
     * and sections, content elements, each with its abstract when it has one.
     *
     * @param array<array-key, mixed> $items
     * @return list<string>
     */
    private static function menu(array $items, int $depth): array
    {
        $lines = [];
        foreach ($items as $item) {
            if (!\is_array($item)) {
                continue;
            }
            $label = self::line((string)($item['nav_title'] ?? '')) ?: self::line((string)($item['title'] ?? $item['header'] ?? ''));
            $url = \is_string($item['url'] ?? null) ? $item['url'] : '';
            if ($label === '') {
                continue;
            }
            $abstract = self::line((string)($item['abstract'] ?? ''));
            $lines[] = str_repeat('  ', $depth) . '- '
                . ($url !== '' ? '[' . $label . '](' . PortableTextMarkdown::url($url) . ')' : $label)
                . ($abstract !== '' ? ': ' . $abstract : '');
            $sections = array_map(
                static fn (mixed $section): array => \is_array($section) ? ['header' => $section['header'] ?? '', 'url' => $url !== '' ? $url . '#c' . (int)($section['uid'] ?? 0) : ''] : [],
                (array)($item['sections'] ?? []),
            );
            array_push($lines, ...self::menu((array)($item['children'] ?? []), $depth + 1), ...self::menu($sections, $depth + 1));
        }

        return $lines;
    }

    private static function strong(string $markdown): string
    {
        return $markdown !== '' ? '**' . $markdown . '**' : '';
    }

    /**
     * The description of a page, else its abstract.
     *
     * @param array<string, mixed> $page
     */
    public static function summary(array $page): string
    {
        return trim((string)($page['description'] ?? '')) ?: trim((string)($page['abstract'] ?? ''));
    }

    /**
     * Plain text as block quote, escaped.
     */
    public static function quote(string $text): string
    {
        return '> ' . str_replace("\n", "\n> ", PortableTextMarkdown::escape($text));
    }

    /**
     * Plain text on one line, escaped.
     */
    public static function line(string $text): string
    {
        return PortableTextMarkdown::escape(trim((string)preg_replace('/\s+/u', ' ', $text)));
    }
}
