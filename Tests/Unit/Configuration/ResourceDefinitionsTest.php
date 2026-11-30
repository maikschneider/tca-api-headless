<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Every resource of the add-on is switched on per site by its site set (forms
 * by their own opt-in), is not cached and exposes only the columns it lists.
 */
final class ResourceDefinitionsTest extends UnitTestCase
{
    private const ENABLED_SETTINGS = ['HeadlessForms' => 'tca_api_headless.forms.enabled'];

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
    public function theResourceIsNotCached(string $file): void
    {
        self::assertFalse($this->definition($file)['cache']['enabled'] ?? null);
    }

    #[Test]
    #[DataProvider('definitionFiles')]
    public function everyColumnIsListedExplicitly(string $file): void
    {
        $columns = $this->definition($file)['columns'] ?? [];

        self::assertNotSame([], $columns);
        foreach ($columns as $column => $config) {
            self::assertNotEmpty($config['groups'] ?? null, $column);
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
