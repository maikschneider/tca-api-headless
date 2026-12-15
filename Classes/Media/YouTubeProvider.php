<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Media;

use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\Rendering\YouTubeRenderer;

/**
 * YouTube embed URLs as core's renderer builds them (youtube-nocookie.com), but
 * without the JavaScript API: its origin would be the API host.
 *
 * @internal
 */
final class YouTubeProvider extends YouTubeRenderer implements OnlineMediaProvider
{
    public function extension(): string
    {
        return 'youtube';
    }

    public function embedUrl(FileReference $media, string $id): string
    {
        return $this->createYouTubeUrl($this->collectOptions(['enablejsapi' => false], $media), $media);
    }
}
