<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Media;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;

/**
 * Finds the poster image of a local video. TYPO3 stores none, so without a
 * poster provider every video has the poster null; the first provider that
 * returns an image wins.
 */
#[AutoconfigureTag(VideoPoster::TAG)]
interface VideoPoster
{
    public const TAG = 'tca_api_headless.video_poster';

    public function poster(FileReference $video): File|FileReference|null;
}
