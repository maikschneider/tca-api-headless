<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Routing;

use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class FrontendBaseTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function urls(): array
    {
        return [
            'page below the site base' => ['https://cms.example.org/', 'https://www.example.org/', 'https://cms.example.org/de/about', 'https://www.example.org/de/about'],
            'site root' => ['https://cms.example.org/', 'https://www.example.org/', 'https://cms.example.org/', 'https://www.example.org/'],
            'frontend base without trailing slash' => ['https://cms.example.org/', 'https://www.example.org', 'https://cms.example.org/about', 'https://www.example.org/about'],
            'query and fragment kept' => ['https://cms.example.org/', 'https://www.example.org/', 'https://cms.example.org/list?page=2&cHash=abc#top', 'https://www.example.org/list?page=2&cHash=abc#top'],
            'site base path replaced' => ['https://example.org/cms/', 'https://www.example.org/app/', 'https://example.org/cms/de/about', 'https://www.example.org/app/de/about'],
            'frontend base with port' => ['https://cms.example.org/', 'http://localhost:4321/', 'https://cms.example.org/about', 'http://localhost:4321/about'],
            'case-insensitive hostname' => ['https://cms.example.org/', 'https://www.example.org/', 'https://CMS.example.org/about', 'https://www.example.org/about'],
            'other host' => ['https://cms.example.org/', 'https://www.example.org/', 'https://cms.example.de/about', 'https://cms.example.de/about'],
            'other port' => ['https://cms.example.org/', 'https://www.example.org/', 'https://cms.example.org:8443/about', 'https://cms.example.org:8443/about'],
            'outside the site base path' => ['https://example.org/cms/', 'https://www.example.org/', 'https://example.org/cmsx/about', 'https://example.org/cmsx/about'],
            'site base without host, URL without host' => ['/', 'https://www.example.org/', '/about', 'https://www.example.org/about'],
            'site base without host, URL with a host' => ['/', 'https://www.example.org/', 'https://example.org/moved', 'https://example.org/moved'],
            'no frontend base' => ['https://cms.example.org/', '', 'https://cms.example.org/about', 'https://cms.example.org/about'],
        ];
    }

    #[Test]
    #[DataProvider('urls')]
    public function aUrlBelowTheSiteBaseMovesToTheFrontendBase(string $siteBase, string $frontendBase, string $url, string $expected): void
    {
        self::assertSame($expected, (new FrontendBase(new NullLogger()))->move($url, $this->site($siteBase, $frontendBase)));
    }

    #[Test]
    public function aSiteBaseWithoutHostHasTheHostOfTheRequest(): void
    {
        $subject = new FrontendBase(new NullLogger());
        $site = $this->site('/', 'https://www.example.org/');

        self::assertSame('https://www.example.org/about', $subject->move('http://cms.example.org/about', $site, new Uri('http://cms.example.org/de/')));
        self::assertSame('http://cms.example.org:8080/about', $subject->move('http://cms.example.org:8080/about', $site, new Uri('http://cms.example.org/de/')));
        self::assertSame('https://example.org/moved', $subject->move('https://example.org/moved', $site, new Uri('http://cms.example.org/de/')));
    }

    #[Test]
    public function theOriginIsSchemeHostAndPortOfTheFrontendBase(): void
    {
        $subject = new FrontendBase(new NullLogger());

        self::assertSame('https://www.example.org', $subject->origin($this->site('https://cms.example.org/', 'https://www.example.org/app/')));
        self::assertSame('http://localhost:4321', $subject->origin($this->site('https://cms.example.org/', 'http://localhost:4321')));
        self::assertNull($subject->origin($this->site('https://cms.example.org/', '')));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidFrontendBases(): array
    {
        return [
            'invalid hostname' => ['https://bad host/'],
            'relative' => ['/app/'],
            'scheme-less' => ['//www.example.org/'],
            'other scheme' => ['ftp://www.example.org/'],
            'query' => ['https://www.example.org/?x=1'],
            'fragment' => ['https://www.example.org/#x'],
        ];
    }

    #[Test]
    #[DataProvider('invalidFrontendBases')]
    public function anInvalidFrontendBaseIsLoggedAndIgnored(string $frontendBase): void
    {
        $logger = new class() extends AbstractLogger {
            /** @var list<mixed> */
            public array $levels = [];

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->levels[] = $level;
            }
        };
        $subject = new FrontendBase($logger);
        $site = $this->site('https://cms.example.org/', $frontendBase);

        self::assertSame('https://cms.example.org/about', $subject->move('https://cms.example.org/about', $site));
        self::assertNull($subject->origin($site));
        self::assertSame(['warning', 'warning'], $logger->levels);
    }

    private function site(string $base, string $frontendBase): Site
    {
        return new Site('main', 1, [
            'base' => $base,
            'languages' => [],
            'settings' => ['tca_api_headless' => ['frontendBase' => $frontendBase]],
        ]);
    }
}
