<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use PHPUnit\Framework\Attributes\Test;

final class DisabledImageProcessingTest extends AbstractImageTestCase
{
    protected array $configurationToUseInTestInstance = [
        'GFX' => ['processor_enabled' => false],
    ];

    #[Test]
    public function anUnchangedWebpDoesNotSendDuplicateSourceCandidates(): void
    {
        copy(__DIR__ . '/../Fixtures/Images/landscape.webp', $this->instancePath . '/fileadmin/landscape.webp');
        $this->getConnectionPool()->getConnectionForTable('sys_file')->update('sys_file', [
            'identifier' => '/landscape.webp',
            'name' => 'landscape.webp',
            'extension' => 'webp',
            'mime_type' => 'image/webp',
        ], ['uid' => 8503]);
        $this->writeSettings(['images' => ['maxWidth' => 4000]]);

        self::assertSame([], $this->content(8502)['image'][0]['variants']['default']['sources']);
    }

    #[Test]
    public function aCropThatCannotBeAppliedHasNoVariant(): void
    {
        $this->writeSettings(['images' => ['maxWidth' => 4000]]);

        $variants = $this->content(8501)['assets'][0]['variants'];

        self::assertSame(['default'], array_keys($variants));
        self::assertSame(3000, $variants['default']['fallback']['width']);
    }

    #[Test]
    public function anImageThatCannotMeetTheMaximumWidthHasNoVariant(): void
    {
        self::assertSame([], $this->content(8502)['image'][0]['variants']);
    }
}
