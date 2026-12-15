<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture;

use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\AbstractOnlineMediaHelper;

/**
 * An online media helper of another extension, for any file extension.
 */
final class OnlineMediaHelper extends AbstractOnlineMediaHelper
{
    public function transformUrlToFile($url, Folder $targetFolder): ?File
    {
        return null;
    }

    public function getPublicUrl(File $file): string
    {
        return sprintf('https://%s.example.org/video/%s', $this->extension, rawurlencode($this->getOnlineMediaId($file)));
    }

    public function getPreviewImage(File $file): string
    {
        return '';
    }

    /**
     * @return array<string, mixed>
     */
    public function getMetaData(File $file): array
    {
        return [];
    }
}
