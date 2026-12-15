<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Media;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use TYPO3\CMS\Core\Resource\FileReference;

/**
 * Describes the files of one TYPO3 online media helper (an entry of
 * $GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['onlineMediaHelpers']) as external
 * media: id and URL come from the helper, the embed URL from the provider.
 * A file of a helper without provider fails like any processor error: it is
 * left out and logged, and in TCA API's debug mode the response fails.
 */
#[AutoconfigureTag(OnlineMediaProvider::TAG)]
interface OnlineMediaProvider
{
    public const TAG = 'tca_api_headless.online_media_provider';

    /**
     * The file extension the online media helper is registered for, e.g. "youtube".
     */
    public function extension(): string;

    /**
     * The URL of the provider's player for the media, without iframe markup.
     *
     * @param string $id the media id of the online media helper
     */
    public function embedUrl(FileReference $media, string $id): string;
}
