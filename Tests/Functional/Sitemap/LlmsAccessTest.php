<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Sitemap;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * The fixture extension members_markdown serves headless_markdown to frontend
 * users only: the full text of llms.txt must not be any more public.
 */
final class LlmsAccessTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/members_markdown',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fe_groups', 'fe_users', 'Llms/llms'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function whoMayNotReadTheMarkdownGetsTheIndexWithoutIt(): void
    {
        $request = static fn (string $query): InternalRequest => new InternalRequest('http://llms-pages.localhost/_api/headless_llms' . $query);
        $member = (new InternalRequestContext())->withFrontendUserId(1);

        self::assertSame(200, $this->executeFrontendSubRequest($request(''))->getStatusCode());
        self::assertStringNotContainsString('headless_markdown', (string)$this->executeFrontendSubRequest($request(''))->getBody());
        self::assertSame(403, $this->executeFrontendSubRequest($request('?full=1'))->getStatusCode());
        self::assertStringContainsString('- [Full text](http://llms-pages.localhost/_api/headless_llms?full=1)', (string)$this->executeFrontendSubRequest($request(''), $member)->getBody());
        $full = $this->executeFrontendSubRequest($request('?full=1'), $member);
        self::assertSame(200, $full->getStatusCode(), (string)$full->getBody());
        self::assertStringContainsString("\n# Llms pages\n", (string)$full->getBody());
    }
}
