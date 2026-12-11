<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * With EXT:redirects, a cached path lookup is flushed when a redirect is
 * edited and expires when one starts or ends.
 */
final class RedirectTest extends AbstractCacheTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'redirects', 'form', 'felogin'];

    /** 2030-01-01 */
    private const AT = 1893456000;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_composition', 'sys_redirect', 'Cache/be_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function creatingARedirectFlushesTheLookup(): void
    {
        self::assertSame([2], self::memberUids($this->warm('/_api/headless_pages?path=/about')));

        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['sys_redirect' => ['NEW1' => [
            'pid' => 0,
            'source_host' => '*',
            'source_path' => '/about',
            'target' => 'https://example.org/new-about',
            'target_statuscode' => 301,
        ]]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        self::assertSame('https://example.org/new-about', $this->fetch('/_api/headless_pages?path=/about', 'MISS')['redirect']['url']);
    }

    #[Test]
    public function aLookupExpiresWhenARedirectStarts(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_redirect')->update('sys_redirect', ['starttime' => self::AT], ['uid' => 7]);
        $this->moveClockTo(self::AT - 3600);

        self::assertArrayNotHasKey('redirect', $this->warm('/_api/headless_pages?path=/scheduled'));

        $this->moveClockTo(self::AT - 60);
        self::assertArrayNotHasKey('redirect', $this->fetch('/_api/headless_pages?path=/scheduled', 'HIT'));

        $this->moveClockTo(self::AT + 60);
        self::assertSame('https://example.org/scheduled', $this->fetch('/_api/headless_pages?path=/scheduled', 'MISS')['redirect']['url']);
    }
}
