<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Http;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * No shared cache may keep an API response to a logged-in frontend user: it
 * can hold what only the user's groups see.
 */
final class PrivateUserResponsesTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['fe_groups', 'fe_users', 'pages_access', 'tt_content_access'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function headlessResponses(): iterable
    {
        yield 'a page' => ['http://localhost/_api/headless_pages/401', 200];
        yield 'the path lookup' => ['http://localhost/_api/headless_pages?path=/access/members', 200];
        yield 'a page in a language' => ['http://localhost/de/_api/headless_pages/401', 200];
        yield 'a navigation' => ['http://localhost/_api/headless_navigation/400', 200];
        yield 'the bootstrap' => ['http://localhost/_api/headless_bootstrap', 200];
        yield 'content' => ['http://localhost/_api/headless_content', 405];
        yield 'a page not found' => ['http://localhost/_api/headless_pages/999999', 404];
    }

    #[Test]
    #[DataProvider('headlessResponses')]
    public function aResponseToAFrontendUserIsPrivate(string $url, int $status): void
    {
        $member = $this->requestAs($url, 1);
        self::assertSame($status, $member->getStatusCode(), (string)$member->getBody());
        self::assertSame('private, no-store', $member->getHeaderLine('Cache-Control'));

        $anonymous = $this->requestAs($url, null);
        self::assertSame('', $anonymous->getHeaderLine('Cache-Control'), 'anonymous responses stay cacheable');
    }

    #[Test]
    public function aResponseThatIsNeverStoredKeepsItsCacheControl(): void
    {
        self::assertSame('no-store', $this->requestAs('http://localhost/_api/headless_forms/999999', 1)->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function aSiteWithoutTheSiteSetIsLeftAlone(): void
    {
        $response = $this->requestAs('http://other.localhost/_api/headless_pages/10', 1);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('', $response->getHeaderLine('Cache-Control'));
    }

    private function requestAs(string $url, ?int $user): ResponseInterface
    {
        $context = new InternalRequestContext();

        return $this->executeFrontendSubRequest(new InternalRequest($url), $user === null ? $context : $context->withFrontendUserId($user));
    }
}
