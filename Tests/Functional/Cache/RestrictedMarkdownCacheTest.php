<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * A cache hit of headless_markdown skips the handler, which checks the read
 * roles of headless_pages, and the cache key doesn't tell credentials apart.
 * So Markdown is cached only where headless_pages is public: the fixture
 * extension members_pages serves it to frontend users only.
 */
final class RestrictedMarkdownCacheTest extends AbstractCacheTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/members_pages',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Markdown/markdown', 'sys_file_storage', 'sys_file', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function markdownOfPagesThatAreNotPublicIsNotCached(): void
    {
        $member = (new InternalRequestContext())->withFrontendUserId(2);
        foreach (['/_api/headless_markdown/9400', '/_api/headless_markdown?path=/markdown'] as $path) {
            for ($request = 0; $request < 2; $request++) {
                $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $path), $member);
                self::assertSame(200, $response->getStatusCode(), $path . ': ' . $response->getBody());
                self::assertSame('MISS', $response->getHeaderLine('X-TCA-API-Cache'), $path);
            }
        }

        self::assertSame(0, $this->getConnectionPool()->getConnectionForTable('cache_tca_api')->count('*', 'cache_tca_api', []));
    }
}
