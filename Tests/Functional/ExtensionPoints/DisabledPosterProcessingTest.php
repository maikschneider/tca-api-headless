<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Content\MediaFixture;
use PHPUnit\Framework\Attributes\Test;

/**
 * The poster of the fixture headless_media without image processing: TYPO3
 * then serves the original, wider than the image profile allows.
 */
final class DisabledPosterProcessingTest extends AbstractApiTestCase
{
    use MediaFixture;

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/headless_media',
    ];

    protected array $configurationToUseInTestInstance = [
        'GFX' => ['processor_enabled' => false],
    ];

    #[Test]
    public function aPosterThatCannotBeScaledDownIsLeftOut(): void
    {
        $this->importMedia();
        copy(__DIR__ . '/../Fixtures/Files/landscape.jpg', $this->instancePath . '/fileadmin/clip.jpg');

        self::assertNull(self::mediaIn($this->json($this->request('http://localhost/_api/headless_pages/8600')))['Clip']['poster']);
    }
}
