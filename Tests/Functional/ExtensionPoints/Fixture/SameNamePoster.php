<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use MaikSchneider\TcaApiHeadless\Media\VideoPoster;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

/**
 * The poster of a video is the JPEG named like it, next to it.
 */
final class SameNamePoster implements VideoPoster
{
    public function poster(FileReference $video): ?File
    {
        $file = $video->getOriginalFile();
        $folder = $file->getParentFolder();
        $name = $file->getNameWithoutExtension() . '.jpg';
        $poster = $folder->hasFile($name) ? $folder->getFile($name) : null;

        return $poster instanceof File ? $poster : null;
    }
}
