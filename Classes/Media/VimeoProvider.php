<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Media;

use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\Rendering\VimeoRenderer;

/**
 * Vimeo embed URLs as core's renderer builds them (with "do not track").
 *
 * @internal
 */
final class VimeoProvider extends VimeoRenderer implements OnlineMediaProvider
{
    public function extension(): string
    {
        return 'vimeo';
    }

    public function embedUrl(FileReference $media, string $id): string
    {
        return $this->createVimeoUrl($this->collectOptions([], $media), $media);
    }
}
