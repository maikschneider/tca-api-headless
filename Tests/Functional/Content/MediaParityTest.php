<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Compares the media descriptors of page 8600 with the video, audio and iframe
 * tags fluid_styled_content renders for the same files.
 */
final class MediaParityTest extends AbstractApiTestCase
{
    use MediaFixture;

    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'fluid_styled_content'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importMedia();
        $this->setUpFrontendRootPage(1, [
            'constants' => ['EXT:fluid_styled_content/Configuration/TypoScript/constants.typoscript'],
            'setup' => [
                'EXT:fluid_styled_content/Configuration/TypoScript/setup.typoscript',
                'EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/tables.typoscript',
            ],
        ]);
    }

    #[Test]
    public function mediaDescriptorsDescribeWhatTheFrontendRenders(): void
    {
        $api = [];
        foreach (self::mediaIn($this->json($this->request('http://localhost/_api/headless_pages/8600'))) as $media) {
            if ($media === null) {
                continue;
            }
            $api[] = match ($media['type']) {
                'external' => ['iframe', $media['embedUrl']],
                default => [
                    $media['type'],
                    parse_url($media['sources'][0]['url'], PHP_URL_PATH),
                    $media['sources'][0]['mimeType'],
                    array_values(array_filter(['controls', 'autoplay', 'muted', 'loop'], static fn (string $flag): bool => $media[$flag])),
                ],
            };
        }

        self::assertCount(5, $api);
        self::assertSame($this->frontend(), $api);
    }

    /**
     * The media tags of the text and media element 8601 in the frontend, with
     * the iframe URL without the JavaScript API (its origin is the frontend's).
     *
     * @return list<array<int, mixed>>
     */
    private function frontend(): array
    {
        $document = new \DOMDocument();
        @$document->loadHTML((string)$this->request('http://localhost/?id=8600')->getBody());
        $xpath = new \DOMXPath($document);

        $media = [];
        foreach ($xpath->query('//div[@id="c8601"]//video | //div[@id="c8601"]//audio | //div[@id="c8601"]//iframe') ?: [] as $tag) {
            if (!$tag instanceof \DOMElement) {
                continue;
            }
            if ($tag->tagName === 'iframe') {
                $media[] = ['iframe', preg_replace('/&enablejsapi=1&origin=[^&]*/', '', $tag->getAttribute('src'))];
                continue;
            }
            $media[] = [
                $tag->tagName,
                '/' . ltrim((string)parse_url($xpath->evaluate('string(source/@src)', $tag), PHP_URL_PATH), '/'),
                $xpath->evaluate('string(source/@type)', $tag),
                array_values(array_filter(['controls', 'autoplay', 'muted', 'loop'], $tag->hasAttribute(...))),
            ];
        }

        return $media;
    }
}
