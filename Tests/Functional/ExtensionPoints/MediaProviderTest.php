<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApiHeadless\Media\MediaDescriptors;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Content\MediaFixture;
use MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture\DailymotionProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Resource\ResourceFactory;

/**
 * The online media provider and the video poster provider of the fixture
 * headless_media: Dailymotion videos are external media, PeerTube videos have
 * a helper but no provider, and a video's poster is the JPEG named like it.
 */
final class MediaProviderTest extends AbstractApiTestCase
{
    use MediaFixture;

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_media',
    ];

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
    public function anOnlineMediaProviderDescribesTheFilesOfItsHelper(): void
    {
        self::assertSame([
            'type' => 'external',
            'provider' => 'dailymotion',
            'id' => self::DAILYMOTION_ID,
            'url' => 'https://dailymotion.example.org/video/' . self::DAILYMOTION_ID,
            'embedUrl' => 'https://geo.dailymotion.com/player.html?video=' . self::DAILYMOTION_ID,
        ], $this->media()['Pitch']);
    }

    #[Test]
    public function onlineMediaOfAHelperWithoutProviderFailExplicitly(): void
    {
        $reference = $this->get(ResourceFactory::class)->getFileReferenceObject(8617);

        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage('File 8607 is online media of "peertube", which has no online media provider.');

        (new MediaDescriptors([new DailymotionProvider()], [], $this->get(OnlineMediaHelperRegistry::class)))->describe($reference, null, static fn (): ?string => null);
    }

    #[Test]
    public function outsideTheDebugModeTheFailingFileIsLeftOut(): void
    {
        $page = $this->json($this->request('http://localhost/_api/headless_pages/8610'));

        self::assertSame([], $page['regions']['main'][0]['assets']);
    }

    #[Test]
    public function aHelperCanHaveOneProviderOnly(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Online media of "dailymotion" files are provided by both');

        new MediaDescriptors([new DailymotionProvider(), new DailymotionProvider()], [], $this->get(OnlineMediaHelperRegistry::class));
    }

    #[Test]
    public function aVideoPosterProviderGivesVideosAPoster(): void
    {
        copy(__DIR__ . '/../Fixtures/Files/landscape.jpg', $this->instancePath . '/fileadmin/clip.jpg');

        $media = $this->media();

        $poster = $media['Autoplaying clip']['poster'];
        self::assertMatchesRegularExpression('#^http://localhost/fileadmin/_processed_/\S+\.jpg$#', $poster);
        self::assertSame(2560, getimagesize($this->instancePath . parse_url($poster, PHP_URL_PATH))[0] ?? null);
        self::assertSame($poster, $media['Clip']['poster']);
        // Audio has no poster.
        self::assertArrayNotHasKey('poster', $media['Jingle']);
    }

    #[Test]
    public function withoutAPosterImageTheVideoHasNone(): void
    {
        // The test instance keeps its files between tests.
        @unlink($this->instancePath . '/fileadmin/clip.jpg');

        self::assertNull($this->media()['Clip']['poster']);
    }
}
