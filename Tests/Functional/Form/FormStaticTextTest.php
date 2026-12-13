<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * StaticText and the rich Checkbox label of the newsletter form (tt_content
 * 1666): the markup of the RTE presets of EXT:form as Portable Text, any
 * other markup as its text, links resolved in the request language. TYPO3 13
 * renders both as plain text.
 */
final class FormStaticTextTest extends AbstractFormTestCase
{
    private const FORM_ID = 'probe-static-text-1666';

    #[Test]
    public function aStaticTextIsPortableTextOfTheFormContentMarkup(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1666');
        $data = $this->uncached($response, 200);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);
        [$intro] = $data['definition']['elements'];

        self::assertSame(['id' => 'intro', 'type' => 'StaticText', 'label' => 'Before you subscribe', 'description' => null], array_diff_key($intro, ['text' => true]));
        self::assertSame(['normal'], array_values(array_unique(array_column($intro['text'], 'style'))));
        self::assertSame(self::byVersion(
            [implode("\n", [
                '<p>Read our <strong>privacy notes</strong> and <i>terms</i>,',
                'or <a href="t3://page?uid=1600" target="_blank" title="Contact">contact us</a>.</p>',
                '<ul><li>Monthly news<ul><li>No ads</li></ul></li><li>Events</li></ul>',
                '<ol><li>Subscribe</li></ol>',
                '<h2>Not <u>part</u> of the preset</h2>',
                '<p><b>Bold</b> <em>emphasis</em> <a href="javascript:window.injected = 1">no link</a><br>Next line<script>window.injected = 1</script><img src="x" onerror="window.injected = 1"></p>',
            ])],
            [
                'Read our **privacy notes** and _terms_, or [contact us](http://localhost/contact _blank Contact).',
                '- Monthly news',
                '  - No ads',
                '- Events',
                '1. Subscribe',
                'Not part of the preset',
                "Bold emphasis no link\nNext line<script>window.injected = 1</script>",
            ],
        ), self::outline($intro['text']));
    }

    #[Test]
    public function aCheckboxLabelIsPortableTextOfTheFormLabelMarkup(): void
    {
        $consent = $this->begin(1666)['definition']['elements'][1];

        self::assertSame(self::byVersion(
            'I agree to the <a href="t3://page?uid=1600">terms</a> and <strong>notes</strong><img src="x" onerror="window.injected = 1">',
            'I agree to the terms and notes',
        ), $consent['label']);
        self::assertSame(self::byVersion(
            ['I agree to the <a href="t3://page?uid=1600">terms</a> and <strong>notes</strong><img src="x" onerror="window.injected = 1">'],
            ['I agree to the [terms](http://localhost/contact) and **notes**'],
        ), self::outline($consent['richLabel']));
    }

    #[Test]
    public function theTextIsTranslatedAndLinksPagesInTheRequestLanguage(): void
    {
        [$intro] = $this->begin(1666, 'http://localhost/de')['definition']['elements'];

        self::assertSame('Bevor Sie sich anmelden', $intro['label']);
        // The thanks page has no German translation: its link keeps only its text.
        self::assertSame(self::byVersion(
            ['<p>Lesen Sie unsere <strong>Datenschutzhinweise</strong> oder <a href="t3://page?uid=1600">schreiben Sie uns</a>, <a href="t3://page?uid=1603">danke</a>.</p>'],
            ['Lesen Sie unsere **Datenschutzhinweise** oder [schreiben Sie uns](http://localhost/de/kontakt), danke.'],
        ), self::outline($intro['text']));
    }

    #[Test]
    public function theTextsAreThoseTheFrontendShows(): void
    {
        $elements = $this->begin(1666)['definition']['elements'];
        [$xpath] = $this->nativePage(self::FORM_ID);
        $text = static fn (string $text): string => (string)preg_replace('/\s+/', '', $text);
        $native = static fn (string $expression): string => $text(self::element($xpath, $expression)->textContent);

        self::assertSame($native(sprintf('//form[@id="%s"]//h2[text()="Before you subscribe"]/following-sibling::*[1]', self::FORM_ID)), $text(implode('', self::outline($elements[0]['text'], false))));
        self::assertSame(rtrim($native(sprintf('//label[@for="%s-consent"]', self::FORM_ID)), '*'), $text(implode('', self::outline($elements[1]['richLabel'], false))));
    }

    #[Test]
    public function aStaticTextTakesNoValue(): void
    {
        $begin = $this->begin(1666);
        self::assertSame(['consent' => null], $begin['values']);

        self::assertSame('unknown_values', $this->uncached($this->submit($begin, ['intro' => 'text', 'consent' => 'yes']), 400)['code']);
        $completed = $this->uncached($this->submit($begin, ['consent' => 'yes']), 200);
        self::assertSame(['format' => 'plain', 'text' => 'You are subscribed.'], $completed['completion']['message']);
    }

    /**
     * Each block as a line: list items indented by level with "-" or "1.",
     * strong as **text**, em as _text_, a link as [text](href target title).
     *
     * @param list<array<string, mixed>> $blocks
     * @return list<string>
     */
    private static function outline(array $blocks, bool $marks = true): array
    {
        return array_map(static function (array $block) use ($marks): string {
            $links = array_column($block['markDefs'], null, '_key');
            $line = '';
            foreach ($block['children'] as $span) {
                $text = $span['text'];
                foreach ($marks ? $span['marks'] : [] as $mark) {
                    $text = match ($mark) {
                        'strong' => '**' . $text . '**',
                        'em' => '_' . $text . '_',
                        default => sprintf('[%s](%s)', $text, implode(' ', array_filter([$links[$mark]['href'], $links[$mark]['target'], $links[$mark]['title']]))),
                    };
                }
                $line .= $text;
            }
            if (!$marks || !isset($block['listItem'])) {
                return $line;
            }

            return str_repeat('  ', $block['level'] - 1) . ($block['listItem'] === 'bullet' ? '- ' : '1. ') . $line;
        }, $blocks);
    }

    /**
     * @template T
     * @param T $typo3v13
     * @param T $typo3v14
     * @return T
     */
    private static function byVersion(mixed $typo3v13, mixed $typo3v14): mixed
    {
        return (new Typo3Version())->getMajorVersion() >= 14 ? $typo3v14 : $typo3v13;
    }
}
