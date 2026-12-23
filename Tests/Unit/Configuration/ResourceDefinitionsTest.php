<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Every resource of the add-on is switched on per site by its site set (forms,
 * login and search by their own opt-in), is cached only on sites that turn the cache
 * on (forms, login, search, Markdown and llms.txt never) and exposes only the columns it lists (login
 * and search none: their handlers answer everything).
 */
final class ResourceDefinitionsTest extends UnitTestCase
{
    private const ENABLED_SETTINGS = [
        'HeadlessForms' => 'tca_api_headless.forms.enabled',
        'HeadlessSession' => 'tca_api_headless.login.enabled',
        'HeadlessPasswordRecovery' => 'tca_api_headless.login.enabled',
        'HeadlessPasswordReset' => 'tca_api_headless.login.enabled',
        'HeadlessSearch' => 'tca_api_headless.search.enabled',
    ];

    private const UNCACHED = ['HeadlessForms', 'HeadlessSession', 'HeadlessPasswordRecovery', 'HeadlessPasswordReset', 'HeadlessSearch', 'HeadlessMarkdown', 'HeadlessLlms'];

    private const WITHOUT_COLUMNS = ['HeadlessSession', 'HeadlessPasswordRecovery', 'HeadlessPasswordReset', 'HeadlessSearch', 'HeadlessSitemap', 'HeadlessBootstrap', 'HeadlessMarkdown', 'HeadlessLlms'];

    protected function setUp(): void
    {
        parent::setUp();
        // Definitions of optional resources ask whether their extension is loaded.
        $packageManager = $this->createMock(PackageManager::class);
        $packageManager->method('isPackageActive')->willReturn(true);
        ExtensionManagementUtility::setPackageManager($packageManager);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function definitionFiles(): array
    {
        $files = glob(__DIR__ . '/../../../Configuration/TcaApi/*.php') ?: [];
        self::assertNotSame([], $files);

        $cases = [];
        foreach ($files as $file) {
            $cases[basename($file, '.php')] = [$file];
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('definitionFiles')]
    public function theResourceIsEnabledByTheSiteSet(string $file): void
    {
        self::assertSame(
            self::ENABLED_SETTINGS[basename($file, '.php')] ?? 'tca_api_headless.enabled',
            $this->definition($file)['general']['enabledSetting'] ?? null,
        );
    }

    #[Test]
    #[DataProvider('definitionFiles')]
    public function theResourceIsCachedOnlyWhereTheSiteTurnsTheCacheOn(string $file): void
    {
        $cache = $this->definition($file)['cache'] ?? [];

        if (in_array(basename($file, '.php'), self::UNCACHED, true)) {
            self::assertSame(['enabled' => false], $cache);
            return;
        }
        self::assertTrue($cache['enabled'] ?? null);
        self::assertSame('tca_api_headless.cache.enabled', $cache['enabledSetting'] ?? null);
    }

    #[Test]
    public function theCacheIsOffByDefault(): void
    {
        $definitions = Yaml::parseFile(__DIR__ . '/../../../Configuration/Sets/TcaApiHeadless/settings.definitions.yaml');

        self::assertSame(['category' => 'TcaApiHeadless', 'type' => 'bool', 'default' => false], $definitions['settings']['tca_api_headless.cache.enabled'] ?? null);
    }

    #[Test]
    #[DataProvider('definitionFiles')]
    public function everyColumnIsListedExplicitly(string $file): void
    {
        $columns = $this->definition($file)['columns'] ?? [];

        self::assertNotSame([], $columns);
        $withoutColumns = in_array(basename($file, '.php'), self::WITHOUT_COLUMNS, true);
        foreach ($columns as $column => $config) {
            $withoutColumns ? self::assertSame([], $config['groups'] ?? null, $column) : self::assertNotEmpty($config['groups'] ?? null, $column);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(string $file): array
    {
        $definition = require $file;
        self::assertIsArray($definition);

        return $definition;
    }
}
