<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Media;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Resource\Rendering\AudioTagRenderer;
use TYPO3\CMS\Core\Resource\Rendering\VideoTagRenderer;

/**
 * How a frontend plays a file, following core's media renderers: the files
 * core plays in a video or audio tag, with the playback flags core renders for
 * them, and the files of online media helpers as external media. Any other
 * file has no descriptor.
 *
 * @internal
 */
final class MediaDescriptors
{
    /** @var array<string, OnlineMediaProvider> */
    private array $providers = [];

    /**
     * @param iterable<OnlineMediaProvider> $providers
     * @param iterable<VideoPoster> $posters
     */
    public function __construct(
        #[AutowireIterator(OnlineMediaProvider::TAG)]
        iterable $providers,
        #[AutowireIterator(VideoPoster::TAG)]
        private readonly iterable $posters,
        private readonly OnlineMediaHelperRegistry $onlineMediaHelperRegistry,
    ) {
        foreach ($providers as $provider) {
            $extension = $provider->extension();
            if (isset($this->providers[$extension])) {
                throw new \InvalidArgumentException(sprintf('Online media of "%s" files are provided by both %s and %s.', $extension, $this->providers[$extension]::class, $provider::class), 1797330001);
            }
            $this->providers[$extension] = $provider;
        }
    }

    /**
     * @param ?string $publicUrl the absolute URL of the file; null in a non-public storage
     * @param \Closure(File|FileReference): ?string $posterUrl the URL of a poster image
     * @return array<string, mixed>|null
     * @throws \UnexpectedValueException for a file of an online media helper without provider
     */
    public function describe(FileReference $file, ?string $publicUrl, \Closure $posterUrl): ?array
    {
        $original = $file->getOriginalFile();
        $helper = $this->onlineMediaHelperRegistry->getOnlineMediaHelper($original);
        if ($helper !== false) {
            $extension = $original->getExtension();
            $provider = $this->providers[$extension] ?? throw new \UnexpectedValueException(sprintf(
                'File %d is online media of "%s", which has no online media provider. Register a class implementing %s for it.',
                $original->getUid(),
                $extension,
                OnlineMediaProvider::class,
            ), 1797330002);
            $id = $helper->getOnlineMediaId($original);
            if ($id === '') {
                return null;
            }

            return [
                'type' => 'external',
                'provider' => $extension,
                'id' => $id,
                'url' => (string)$helper->getPublicUrl($original),
                'embedUrl' => $provider->embedUrl($file, $id),
            ];
        }

        $type = match (true) {
            (new VideoTagRenderer())->canRender($file) => 'video',
            (new AudioTagRenderer())->canRender($file) => 'audio',
            default => null,
        };
        if ($type === null || $publicUrl === null) {
            return null;
        }
        $autoplay = (bool)$file->getProperty('autoplay');
        $media = [
            'type' => $type,
            'sources' => [['url' => $publicUrl, 'mimeType' => $file->getMimeType()]],
        ];
        if ($type === 'video') {
            $media['poster'] = $this->poster($file, $posterUrl);
        }

        // Core stores only autoplay; it mutes autoplaying videos.
        return $media + [
            'autoplay' => $autoplay,
            'loop' => false,
            'muted' => $type === 'video' && $autoplay,
            'controls' => true,
        ];
    }

    /**
     * @param \Closure(File|FileReference): ?string $posterUrl
     */
    private function poster(FileReference $video, \Closure $posterUrl): ?string
    {
        foreach ($this->posters as $provider) {
            $poster = $provider->poster($video);
            if ($poster !== null) {
                return $posterUrl($poster);
            }
        }

        return null;
    }
}
