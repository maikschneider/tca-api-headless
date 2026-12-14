<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use PHPUnit\Framework\Attributes\Test;

/**
 * Compares the images elements of page 8500 with what fluid_styled_content
 * renders for them: the gallery position, columns and border, the zoom link,
 * the alternative text, title and caption of each image, and a set image width.
 */
final class ImageParityTest extends AbstractImageTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'fluid_styled_content'];

    /**
     * The gallery position of imageorient as the documentation describes it for
     * frontends: horizontal, vertical, and whether text wraps around the images.
     */
    private const ORIENTATIONS = [
        0 => ['center', 'above', false], 1 => ['right', 'above', false], 2 => ['left', 'above', false],
        8 => ['center', 'below', false], 9 => ['right', 'below', false], 10 => ['left', 'below', false],
        17 => ['right', 'intext', false], 18 => ['left', 'intext', false],
        25 => ['right', 'intext', true], 26 => ['left', 'intext', true],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpFrontendRootPage(1, [
            'constants' => ['EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript'],
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/tables.typoscript',
            ],
        ]);
    }

    #[Test]
    public function imageElementsSendWhatTheFrontendRenders(): void
    {
        $this->assertParity('', [8501, 8502]);
        $this->assertParity('/de', [8501]);
    }

    #[Test]
    public function aSetImageWidthIsTheWidthTheFrontendRenders(): void
    {
        $content = $this->content(8502);
        $frontend = $this->frontend('')[8502];

        self::assertSame(300, $content['imagewidth']);
        self::assertSame([$content['imagewidth']], array_column($frontend['images'], 'width'));
        // The srcset has a candidate at least as wide.
        $widths = array_column($content['image'][0]['variants']['default']['sources'][0]['srcset'], 'width');
        self::assertNotSame([], array_filter($widths, static fn (int $width): bool => $width >= 300));
    }

    /**
     * @param list<int> $uids the default-language uids of the elements to compare
     */
    private function assertParity(string $language, array $uids): void
    {
        $frontend = $this->frontend($language);
        foreach ($uids as $uid) {
            $content = $this->content($uid, $language);
            [$horizontal, $vertical, $noWrap] = self::ORIENTATIONS[$content['imageorient']];
            $files = $content['assets'] ?? $content['image'];

            self::assertSame([
                'horizontal' => $horizontal,
                'vertical' => $vertical,
                'noWrap' => $noWrap,
                'columns' => $content['imagecols'],
                'border' => $content['imageborder'] === 1,
                'images' => array_map(static fn (array $file): array => [
                    'zoom' => $content['image_zoom'] === 1,
                    'alt' => $file['metadata']['alternative'] ?? '',
                    'title' => $file['metadata']['title'],
                    'caption' => $file['metadata']['description'],
                ], $files),
            ], array_replace($frontend[$uid] ?? [], ['images' => array_map(
                static fn (array $image): array => array_diff_key($image, ['width' => true]),
                $frontend[$uid]['images'] ?? [],
            )]), 'Element ' . $uid . $language);
        }
    }

    /**
     * The image elements of the frontend page by content uid.
     *
     * @return array<int, array<string, mixed>>
     */
    private function frontend(string $language): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML((string)$this->request('http://localhost' . $language . '/?id=8500')->getBody());
        $xpath = new \DOMXPath($document);

        $elements = [];
        foreach ($xpath->query('//div[contains(@class, "ce-textpic") or contains(@class, "ce-image")]') ?: [] as $element) {
            if (!$element instanceof \DOMElement) {
                continue;
            }
            $uid = (int)substr((string)$xpath->evaluate('string(ancestor::div[starts-with(@id, "c")][1]/@id)', $element), 1);
            $classes = explode(' ', $element->getAttribute('class'));
            $gallery = $xpath->query('.//div[contains(@class, "ce-gallery")]', $element);
            $gallery = $gallery !== false ? $gallery->item(0) : null;
            $images = [];
            foreach ($xpath->query('.//figure', $element) ?: [] as $figure) {
                if (!$figure instanceof \DOMElement) {
                    continue;
                }
                $caption = trim((string)$xpath->evaluate('string(figcaption)', $figure));
                $images[] = [
                    'zoom' => str_contains((string)$xpath->evaluate('string(.//a/@href)', $figure), 'tx_cms_showpic'),
                    'alt' => (string)$xpath->evaluate('string(.//img/@alt)', $figure),
                    'title' => $xpath->evaluate('count(.//img/@title)', $figure) > 0 ? (string)$xpath->evaluate('string(.//img/@title)', $figure) : null,
                    'caption' => $caption !== '' ? $caption : null,
                    'width' => (int)$xpath->evaluate('string(.//img/@width)', $figure),
                ];
            }
            $elements[$uid] = [
                'horizontal' => array_values(array_intersect(['center', 'right', 'left'], array_map(static fn (string $class): string => substr($class, 3), $classes)))[0] ?? null,
                'vertical' => array_values(array_intersect(['above', 'intext', 'below'], array_map(static fn (string $class): string => substr($class, 3), $classes)))[0] ?? null,
                'noWrap' => \in_array('ce-nowrap', $classes, true),
                'columns' => $gallery instanceof \DOMElement ? (int)$gallery->getAttribute('data-ce-columns') : null,
                'border' => $gallery instanceof \DOMElement && str_contains($gallery->getAttribute('class'), 'ce-border'),
                'images' => $images,
            ];
        }

        return $elements;
    }
}
