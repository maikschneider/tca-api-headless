<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Composition;

use MaikSchneider\TcaApiHeadless\Composition\ErrorPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ErrorPageTest extends UnitTestCase
{
    private const PAGE = ['errorHandler' => 'Page', 'errorContentSource' => 't3://page?uid=2'];

    /**
     * @return array<string, array{array<mixed>, string|null}>
     */
    public static function errorHandlings(): array
    {
        return [
            'none' => [[], null],
            'page for 404' => [[['errorCode' => 404, ...self::PAGE]], 't3://page?uid=2'],
            'code as string' => [[['errorCode' => '404', ...self::PAGE]], 't3://page?uid=2'],
            'page for every code' => [[['errorCode' => 0, ...self::PAGE]], 't3://page?uid=2'],
            'page for another code' => [[['errorCode' => 403, ...self::PAGE]], null],
            '404 before every code' => [[['errorCode' => 404, ...self::PAGE], ['errorCode' => 0, 'errorHandler' => 'Page', 'errorContentSource' => 't3://page?uid=3']], 't3://page?uid=2'],
            'Fluid for 404 before a page for every code' => [[['errorCode' => 0, ...self::PAGE], ['errorCode' => 404, 'errorHandler' => 'Fluid', 'errorFluidTemplate' => 'EXT:x/404.html']], null],
            'last handler of a code wins' => [[['errorCode' => 404, ...self::PAGE], ['errorCode' => 404, 'errorHandler' => 'Page', 'errorContentSource' => 't3://page?uid=3']], 't3://page?uid=3'],
            'PHP handler' => [[['errorCode' => 404, 'errorHandler' => 'PHP', 'errorPhpClassFQCN' => 'X']], null],
            'external URL' => [[['errorCode' => 404, 'errorHandler' => 'Page', 'errorContentSource' => 'https://example.org/404']], null],
            'no source' => [[['errorCode' => 404, 'errorHandler' => 'Page']], null],
        ];
    }

    /**
     * @param array<mixed> $errorHandling
     */
    #[Test]
    #[DataProvider('errorHandlings')]
    public function theSourceIsTheOneOfThePageHandlerCoreWouldPickFor404(array $errorHandling, ?string $source): void
    {
        self::assertSame($source, ErrorPage::contentSource($errorHandling));
    }
}
