<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * JSON sitemaps are cached and flushed by edits of pages; XML sitemaps are never
 * cached, since a cache hit always answers JSON.
 */
final class SitemapCacheTest extends AbstractCacheTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function aNewPageFlushesTheCachedSitemap(): void
    {
        self::assertNotContains('http://localhost/new', array_column($this->warm('/_api/headless_sitemap?sitemap=pages')['urls'], 'loc'));
        $this->warm('/_api/headless_sitemap');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => ['NEW1' => ['pid' => 1, 'title' => 'New', 'slug' => '/new', 'doktype' => 1, 'hidden' => 0]]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        self::assertContains('http://localhost/new', array_column($this->fetch('/_api/headless_sitemap?sitemap=pages', 'MISS')['urls'], 'loc'));
        $this->fetch('/_api/headless_sitemap', 'MISS');
    }

    #[Test]
    public function theCachedSitemapExpiresWhenAPageStarts(): void
    {
        $start = 1893456000;
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => $start], ['uid' => 2]);
        $this->moveClockTo($start - 3600);
        self::assertNotContains('http://localhost/about', array_column($this->warm('/_api/headless_sitemap?sitemap=pages')['urls'], 'loc'));

        $this->moveClockTo($start + 60);

        self::assertContains('http://localhost/about', array_column($this->fetch('/_api/headless_sitemap?sitemap=pages', 'MISS')['urls'], 'loc'));
    }

    #[Test]
    public function aSiteBaseWithoutHostIsNotCached(): void
    {
        $configFile = $this->instancePath . '/typo3conf/sites/main/config.yaml';
        file_put_contents($configFile, str_replace("base: 'http://localhost/'", "base: '/'", (string)file_get_contents($configFile)));
        $this->get(CacheManager::class)->getCache('core')->flush();

        foreach (['http://localhost', 'http://api.example.org'] as $origin) {
            $urls = array_column($this->json($this->request($origin . '/_api/headless_sitemap?sitemap=pages'))['urls'], 'loc');
            self::assertContains($origin . '/about', $urls);
        }
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('cache_tca_api')->count('*', 'cache_tca_api', []));
    }

    #[Test]
    public function xmlIsNeverCached(): void
    {
        foreach (['/_api/headless_sitemap?format=xml', '/_api/headless_sitemap?sitemap=pages&format=xml'] as $path) {
            for ($request = 0; $request < 2; $request++) {
                $response = $this->request('http://localhost' . $path);
                self::assertSame(200, $response->getStatusCode());
                self::assertSame('application/xml; charset=utf-8', $response->getHeaderLine('Content-Type'));
                self::assertSame('', $response->getHeaderLine('X-TCA-API-Cache'));
            }
        }
    }
}
