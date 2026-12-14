<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The images of page 8500 (Fixtures/Images/images.csv): a text and media
 * element with a landscape image (3000 × 2000, crop variants "default" and
 * "square") and a small PNG, an images element with the landscape image
 * without crop variants, and a text and media element with a PDF and an SVG.
 */
abstract class AbstractImageTestCase extends AbstractApiTestCase
{
    // Copied in setUp() instead, so tests can change the site settings.
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $this->get(CacheManager::class)->getCache('core')->flush();
        foreach (['sys_file_storage', 'sys_file', 'sys_file_metadata'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Images/images.csv');
        if (!is_dir($this->instancePath . '/fileadmin')) {
            mkdir($this->instancePath . '/fileadmin');
        }
        foreach (['Files/og-image.png', 'Files/landscape.jpg', 'Images/vector.svg'] as $file) {
            copy(__DIR__ . '/../Fixtures/' . $file, $this->instancePath . '/fileadmin/' . basename($file));
        }
        file_put_contents($this->instancePath . '/fileadmin/brochure.pdf', '%PDF-1.4');
    }

    /**
     * Asserts a variant whose files have the sent sizes: the fallback in a format,
     * and per format of the sources the widths of its srcset.
     *
     * @param array<string, mixed> $variant
     * @param array{int, int} $size
     * @param array<string, list<int>> $sources
     */
    protected function assertVariant(array $variant, string $fallbackFormat, array $size, array $sources): void
    {
        self::assertSame($size, [$variant['fallback']['width'], $variant['fallback']['height']]);
        self::assertMatchesRegularExpression('#^http://localhost/fileadmin/\S+\.' . $fallbackFormat . '$#', $variant['fallback']['url']);
        self::assertSame($size, $this->sizeOf($variant['fallback']['url']));

        self::assertSame(array_keys($sources), array_column($variant['sources'], 'format'));
        foreach ($variant['sources'] as $source) {
            self::assertSame($sources[$source['format']], array_column($source['srcset'], 'width'));
            foreach ($source['srcset'] as $candidate) {
                self::assertMatchesRegularExpression('#^http://localhost/fileadmin/_processed_/\S+\.' . $source['format'] . '$#', $candidate['url']);
                self::assertSame($candidate['width'], $this->sizeOf($candidate['url'])[0]);
            }
        }
    }

    /**
     * The size of the file of a URL in the test instance.
     *
     * @return array{int, int}
     */
    protected function sizeOf(string $url): array
    {
        $size = getimagesize($this->instancePath . parse_url($url, PHP_URL_PATH));
        self::assertIsArray($size, $url);

        return [$size[0], $size[1]];
    }

    /**
     * @return array<string, mixed>
     */
    protected function content(int $uid, string $language = ''): array
    {
        $page = $this->json($this->request('http://localhost' . $language . '/_api/headless_pages/8500'));
        foreach ($page['regions']['main'] as $content) {
            if ($content['uid'] === $uid) {
                return $content;
            }
        }
        self::fail('No content ' . $uid);
    }

    /**
     * @param array<string, mixed> $settings settings of tca_api_headless
     */
    protected function writeSettings(array $settings): void
    {
        $file = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        $all = Yaml::parseFile($file);
        $all['tca_api_headless'] = array_replace_recursive($all['tca_api_headless'], $settings);
        file_put_contents($file, Yaml::dump($all, 5));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }
}
