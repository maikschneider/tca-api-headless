<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * The fixture extension members_pages serves headless_pages to frontend users
 * only, and its path lookup only to the group 2 (fe_user 2, not 1), without
 * previews: the Markdown of a page must not be any more public than the page.
 */
final class MarkdownAccessTest extends AbstractApiTestCase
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

    /**
     * @return iterable<string, array{int, array<string, int>}>
     */
    public static function audiences(): iterable
    {
        $uid = ['/_api/headless_pages/9400' => 200, '/_api/headless_markdown/9400' => 200];
        $path = ['/_api/headless_pages?path=/markdown' => 200, '/_api/headless_markdown?path=/markdown' => 200];

        yield 'anonymous' => [0, array_map(static fn (): int => 403, [...$uid, ...$path])];
        yield 'a member without the lookup' => [1, [...$uid, ...array_map(static fn (): int => 403, $path)]];
        yield 'a member with the lookup' => [2, [...$uid, ...$path]];
    }

    /**
     * @param array<string, int> $statuses
     */
    #[Test]
    #[DataProvider('audiences')]
    public function whoMayNotReadThePageMayNotReadItsMarkdown(int $frontendUser, array $statuses): void
    {
        $context = $frontendUser > 0 ? (new InternalRequestContext())->withFrontendUserId($frontendUser) : new InternalRequestContext();
        foreach ($statuses as $url => $status) {
            $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost' . $url), $context);
            self::assertSame($status, $response->getStatusCode(), $url . ': ' . $response->getBody());
            if ($frontendUser > 0 && $status === 200) {
                self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'), $url);
            }
        }
    }

    #[Test]
    public function whoMayNotReadThePagesGetsNoFullTextOfLlmsTxt(): void
    {
        self::assertSame(200, $this->request('http://localhost/_api/headless_llms')->getStatusCode());
        self::assertSame(403, $this->request('http://localhost/_api/headless_llms?full=1')->getStatusCode());
        $member = (new InternalRequestContext())->withFrontendUserId(1);
        self::assertSame(200, $this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_llms?full=1'), $member)->getStatusCode());
    }

    #[Test]
    public function withoutPreviewsOfHeadlessPagesItsMarkdownHasNone(): void
    {
        $context = (new InternalRequestContext())->withFrontendUserId(2)->withBackendUserId(9400);
        $preview = static fn (string $url): InternalRequest => (new InternalRequest('http://localhost' . $url))->withAddedHeader('X-TCA-API-Preview', '1');

        self::assertSame(404, $this->executeFrontendSubRequest($preview('/_api/headless_pages/9406'), $context)->getStatusCode());
        self::assertSame(403, $this->executeFrontendSubRequest($preview('/_api/headless_markdown/9406'), $context)->getStatusCode());
    }
}
