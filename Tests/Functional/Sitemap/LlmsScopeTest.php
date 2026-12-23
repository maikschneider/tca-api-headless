<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Sitemap;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * The fixture extension scoped_credential authenticates a service credential
 * with the scopes of its request header: the full text of llms.txt needs the
 * read scopes of headless_markdown and headless_pages too.
 */
final class LlmsScopeTest extends AbstractApiTestCase
{
    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/scoped_credential',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Llms/llms.csv');
    }

    #[Test]
    public function aCredentialNeedsTheReadScopesOfTheMarkdownAndThePages(): void
    {
        $request = static fn (string $query, string $scopes): InternalRequest => (new InternalRequest('http://llms-pages.localhost/_api/headless_llms' . $query))
            ->withAddedHeader(ScopedCredentialAuthenticator::HEADER, $scopes);

        $index = $this->executeFrontendSubRequest($request('', 'headless_llms:read, headless_markdown:read'));
        self::assertSame(200, $index->getStatusCode(), (string)$index->getBody());
        self::assertStringNotContainsString('?full=1', (string)$index->getBody());
        self::assertSame(403, $this->executeFrontendSubRequest($request('?full=1', 'headless_llms:read, headless_markdown:read'))->getStatusCode());
        self::assertSame(403, $this->executeFrontendSubRequest($request('?full=1', 'headless_llms:read, headless_pages:read'))->getStatusCode());
        self::assertSame(200, $this->executeFrontendSubRequest($request('?full=1', 'headless_llms:read, headless_markdown:read, headless_pages:read'))->getStatusCode());
    }
}
