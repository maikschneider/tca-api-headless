<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The cached bootstrap of the site "main", whose navigation "main" starts from
 * page 1, is flushed and expires with the pages of its navigations.
 */
final class BootstrapCacheTest extends AbstractCacheTestCase
{
    private const START = 1893456000;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Cache/be_users.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(2));
    }

    #[Test]
    public function editingAPageOfANavigationFlushesTheBootstrap(): void
    {
        $this->warm('/_api/headless_bootstrap');

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['pages' => [2 => ['nav_title' => 'About the team']]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);

        self::assertContains('About the team', array_column($this->fetch('/_api/headless_bootstrap', 'MISS')['navigations']['main']['children'], 'nav_title'));
    }

    #[Test]
    public function theBootstrapExpiresWhenAPageOfANavigationStarts(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => self::START], ['uid' => 2]);
        $this->moveClockTo(self::START - 3600);
        self::assertNotContains(2, array_column($this->warm('/_api/headless_bootstrap')['navigations']['main']['children'], 'uid'));

        $this->moveClockTo(self::START + 60);

        self::assertContains(2, array_column($this->fetch('/_api/headless_bootstrap', 'MISS')['navigations']['main']['children'], 'uid'));
    }

    #[Test]
    public function theBootstrapExpiresWhenThePageOfAMissingNavigationStarts(): void
    {
        $this->addNavigation('later:2');
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => self::START], ['uid' => 2]);
        $this->moveClockTo(self::START - 3600);
        self::assertNull($this->warm('/_api/headless_bootstrap')['navigations']['later']);

        $this->moveClockTo(self::START + 60);

        self::assertSame(2, $this->fetch('/_api/headless_bootstrap', 'MISS')['navigations']['later']['uid']);
    }

    #[Test]
    public function theBootstrapExpiresWhenTheTranslationOfAMissingNavigationStarts(): void
    {
        $this->addNavigation('later:2');
        // The German translation of page 2.
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['starttime' => self::START], ['uid' => 21]);
        $this->moveClockTo(self::START - 3600);
        self::assertNull($this->warm('/de/_api/headless_bootstrap')['navigations']['later']);

        $this->moveClockTo(self::START + 60);

        self::assertSame(2, $this->fetch('/de/_api/headless_bootstrap', 'MISS')['navigations']['later']['uid']);
    }

    #[Test]
    public function aSiteBaseWithoutHostIsNotCached(): void
    {
        $configFile = $this->instancePath . '/typo3conf/sites/main/config.yaml';
        file_put_contents($configFile, str_replace("base: 'http://localhost/'", "base: '/'", (string)file_get_contents($configFile)));
        // Without navigations, whose own reads would skip the cache too.
        $settingsFile = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        $settings = Yaml::parseFile($settingsFile);
        unset($settings['tca_api_headless']['bootstrap']);
        file_put_contents($settingsFile, Yaml::dump($settings, 99, 2));
        $this->get(CacheManager::class)->getCache('core')->flush();

        foreach (['http://localhost', 'http://api.example.org'] as $origin) {
            self::assertSame($origin . '/', $this->json($this->request($origin . '/_api/headless_bootstrap'))['site']['frontendBase']);
        }
        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('cache_tca_api')->count('*', 'cache_tca_api', []));
    }

    private function addNavigation(string $entry): void
    {
        $file = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        $settings = Yaml::parseFile($file);
        $settings['tca_api_headless']['bootstrap']['navigations'][] = $entry;
        file_put_contents($file, Yaml::dump($settings, 99, 2));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }
}
