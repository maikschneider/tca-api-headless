<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use MaikSchneider\TcaApiHeadless\Media\OnlineMediaProvider;
use TYPO3\CMS\Core\Resource\FileReference;

final class DailymotionProvider implements OnlineMediaProvider
{
    public function extension(): string
    {
        return 'dailymotion';
    }

    public function embedUrl(FileReference $media, string $id): string
    {
        return 'https://geo.dailymotion.com/player.html?video=' . rawurlencode($id) . ($media->getProperty('autoplay') ? '&autoplay=1' : '');
    }
}
