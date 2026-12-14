<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use PHPUnit\Framework\Attributes\Test;

/**
 * Content images processed with ImageMagick, which writes AVIF.
 */
final class AvifImageProfileTest extends AbstractImageTestCase
{
    protected array $configurationToUseInTestInstance = [
        'GFX' => ['processor' => 'ImageMagick', 'processor_path' => '/usr/bin/'],
    ];

    #[Test]
    public function theSiteSetsTheWidthsFormatsAndMaxWidthOfTheProfile(): void
    {
        $this->writeSettings(['images' => ['widths' => ['800', '400'], 'formats' => ['avif', 'webp'], 'maxWidth' => 1200]]);

        [$landscape] = $this->content(8501)['assets'];

        $this->assertVariant($landscape['variants']['default'], 'jpg', [1200, 800], ['avif' => [400, 800, 1200], 'webp' => [400, 800, 1200]]);
        $this->assertVariant($landscape['variants']['square'], 'jpg', [1200, 1200], ['avif' => [400, 800, 1200], 'webp' => [400, 800, 1200]]);
    }
}
