<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Upload;

use TYPO3\CMS\Core\Http\UploadedFile;

/**
 * The uploads of one interaction: the quarantine folder its files wait in
 * (null if the site has none), the seed of the interaction's own folder
 * there, the files a submission sent by the name of their part and the files
 * the interaction holds by upload id.
 *
 * @internal
 */
final readonly class Uploads
{
    /**
     * @param array<string, UploadedFile> $parts
     * @param array<string, int> $held sys_file uids by upload id
     */
    public function __construct(
        public ?string $quarantine,
        public string $seed,
        public array $parts = [],
        public array $held = [],
    ) {
    }
}
