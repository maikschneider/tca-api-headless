<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Media\MediaDescriptors;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * Media descriptors of videos, audio and online media, as core's media
 * renderers play them.
 */
final class MediaTest extends AbstractApiTestCase
{
    use MediaFixture;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importMedia();
    }

    /**
     * @return array<string, mixed>
     */
    private function media(): array
    {
        return self::mediaIn($this->json($this->request('http://localhost/_api/headless_pages/8600')));
    }

    #[Test]
    public function videosAndAudioThatCorePlaysHaveSourcesAndPlaybackFlags(): void
    {
        $media = $this->media();

        self::assertSame([
            'type' => 'video',
            'sources' => [['url' => 'http://localhost/fileadmin/clip.mp4', 'mimeType' => 'video/mp4']],
            'poster' => null,
            'autoplay' => true,
            'loop' => false,
            'muted' => true,
            'controls' => true,
        ], $media['Autoplaying clip']);
        self::assertSame([
            'type' => 'video',
            'sources' => [['url' => 'http://localhost/fileadmin/clip.webm', 'mimeType' => 'video/webm']],
            'poster' => null,
            'autoplay' => false,
            'loop' => false,
            'muted' => false,
            'controls' => true,
        ], $media['Clip']);
        // Core mutes autoplaying videos only.
        self::assertSame([
            'type' => 'audio',
            'sources' => [['url' => 'http://localhost/fileadmin/jingle.mp3', 'mimeType' => 'audio/mpeg']],
            'autoplay' => true,
            'loop' => false,
            'muted' => false,
            'controls' => true,
        ], $media['Jingle']);
    }

    #[Test]
    public function youTubeAndVimeoVideosAreExternalMediaWithAnEmbedUrl(): void
    {
        $media = $this->media();

        self::assertSame([
            'type' => 'external',
            'provider' => 'youtube',
            'id' => self::YOUTUBE_ID,
            'url' => 'https://www.youtube.com/watch?v=' . self::YOUTUBE_ID,
            'embedUrl' => 'https://www.youtube-nocookie.com/embed/' . self::YOUTUBE_ID . '?autohide=1&controls=1&autoplay=1&mute=1',
        ], $media['Intro']);
        self::assertSame([
            'type' => 'external',
            'provider' => 'vimeo',
            'id' => self::VIMEO_ID,
            'url' => 'https://vimeo.com/' . self::VIMEO_ID,
            'embedUrl' => 'https://player.vimeo.com/video/' . self::VIMEO_ID . '?dnt=1&title=0&byline=0&portrait=0',
        ], $media['Talk']);
    }

    #[Test]
    public function otherFilesHaveNoMediaDescriptor(): void
    {
        $media = $this->media();

        // Core plays no QuickTime, and no helper is registered for Dailymotion files.
        self::assertNull($media['QuickTime clip']);
        self::assertNull($media['Pitch']);
        // A hidden file reference is left out.
        self::assertSame(['Autoplaying clip', 'Clip', 'Jingle', 'Intro', 'Talk', 'QuickTime clip', 'Pitch'], array_keys($media));
    }

    #[Test]
    public function aVideoWithoutPublicUrlHasNoMediaDescriptor(): void
    {
        $descriptors = new MediaDescriptors([], [], $this->get(OnlineMediaHelperRegistry::class));
        $reference = $this->get(ResourceFactory::class)->getFileReferenceObject(8611);

        self::assertNull($descriptors->describe($reference, null, static fn (): ?string => null));
    }

    #[Test]
    public function pageMediaHaveMediaDescriptorsToo(): void
    {
        $page = $this->json($this->request('http://localhost/_api/headless_pages/8600'));

        self::assertSame('video', $page['media'][0]['media']['type']);
        self::assertSame('http://localhost/fileadmin/clip.webm', $page['media'][0]['media']['sources'][0]['url']);
    }

    #[Test]
    public function mediaDescriptorsAreTypedInTheOpenApiDocument(): void
    {
        $document = $this->openApiDocument('main');

        $schemas = $document['components']['schemas'];
        self::assertSame(
            ['#/components/schemas/HeadlessVideo', '#/components/schemas/HeadlessAudio', '#/components/schemas/HeadlessExternalMedia'],
            array_column($schemas['HeadlessImage']['properties']['media']['oneOf'], '$ref'),
        );
        self::assertSame(['type', 'sources', 'poster', 'autoplay', 'loop', 'muted', 'controls'], $schemas['HeadlessVideo']['required']);
        self::assertSame(['type', 'sources', 'autoplay', 'loop', 'muted', 'controls'], $schemas['HeadlessAudio']['required']);
        self::assertSame(['type', 'provider', 'id', 'url', 'embedUrl'], $schemas['HeadlessExternalMedia']['required']);

        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://localhost/_api/headless_pages/8600'));
    }
}
