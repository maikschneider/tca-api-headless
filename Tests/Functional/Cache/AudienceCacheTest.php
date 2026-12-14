<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Cache;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * With the cache on, a response cached for one audience (anonymous, the member
 * in group 1, the partner in group 2) is never served to another: for every
 * endpoint of the access fixtures, cold for one audience, then warm for
 * another, in both orders. Each audience gets real cache hits of its own.
 */
final class AudienceCacheTest extends AbstractCacheTestCase
{
    private const USERS = ['anonymous' => null, 'member' => 1, 'partner' => 2];

    private const PATHS = [
        '/_api/headless_pages/400', '/_api/headless_pages/401', '/_api/headless_pages/402', '/_api/headless_pages/403',
        '/_api/headless_pages/404', '/_api/headless_pages/405', '/_api/headless_pages/406', '/_api/headless_pages/407',
        '/_api/headless_pages/408', '/_api/headless_pages/409', '/_api/headless_pages/419',
        '/de/_api/headless_pages/400', '/de/_api/headless_pages/401', '/de/_api/headless_pages/402', '/de/_api/headless_pages/403',
        '/de/_api/headless_pages/408',
        '/_api/headless_pages?path=/access/members', '/_api/headless_pages?path=/access/partners', '/_api/headless_pages?path=/access/partners/page',
        '/_api/headless_pages?path=/access/any-login', '/_api/headless_pages?path=/access/hide-at-login',
        '/de/_api/headless_pages?path=/zugang/mitglieder', '/de/_api/headless_pages?path=/zugang/uebersetzt-fuer-mitglieder',
        '/_api/headless_navigation/400', '/de/_api/headless_navigation/400',
        '/_api/headless_navigation/400?depth=1',
        '/_api/headless_bootstrap', '/de/_api/headless_bootstrap',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fe_groups', 'fe_users', 'pages_access', 'tt_content_access', 'sys_file_storage', 'sys_file', 'sys_file_metadata', 'sys_file_reference_access'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function audiencePairs(): iterable
    {
        foreach (array_keys(self::USERS) as $first) {
            foreach (array_keys(self::USERS) as $second) {
                if ($first !== $second) {
                    yield $first . ' then ' . $second => [$first, $second];
                }
            }
        }
    }

    #[Test]
    #[DataProvider('audiencePairs')]
    public function aResponseCachedForOneAudienceIsNotServedToAnother(string $first, string $second): void
    {
        $reused = [];
        foreach (self::PATHS as $path) {
            $this->flush();
            $expected = $this->requestAs($path, $second);
            $this->flush();
            $this->requestAs($path, $first);
            $actual = $this->requestAs($path, $second);

            if ([$actual->getStatusCode(), (string)$actual->getBody()] !== [$expected->getStatusCode(), (string)$expected->getBody()]) {
                $reused[] = sprintf('%s: %d %s, expected %d', $path, $actual->getStatusCode(), $actual->getHeaderLine('X-TCA-API-Cache'), $expected->getStatusCode());
            }
        }

        self::assertSame([], $reused);
    }

    #[Test]
    public function everyAudienceGetsHitsOfItsOwn(): void
    {
        foreach (['/_api/headless_pages/400', '/_api/headless_pages?path=/access', '/_api/headless_navigation/400', '/_api/headless_bootstrap'] as $path) {
            foreach (array_keys(self::USERS) as $audience) {
                self::assertSame('MISS', $this->requestAs($path, $audience)->getHeaderLine('X-TCA-API-Cache'), $audience . ' ' . $path);
                self::assertSame('HIT', $this->requestAs($path, $audience)->getHeaderLine('X-TCA-API-Cache'), $audience . ' ' . $path);
            }
        }
    }

    private function flush(): void
    {
        $this->get(CacheManager::class)->getCache('tca_api')->flush();
    }

    private function requestAs(string $path, string $audience): ResponseInterface
    {
        $context = new InternalRequestContext();
        if (self::USERS[$audience] !== null) {
            $context = $context->withFrontendUserId(self::USERS[$audience]);
        }

        return $this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $path), $context);
    }
}
