<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Search;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Site "main" turns search on, but EXT:indexed_search is not installed.
 */
final class WithoutIndexedSearchTest extends AbstractApiTestCase
{
    #[Test]
    public function thereIsNoSearchResource(): void
    {
        self::assertSame(404, $this->request('http://localhost/_api/headless_search?q=home')->getStatusCode());
        self::assertArrayNotHasKey('/_api/headless_search', $this->openApiDocument('main')['paths']);
    }

    #[Test]
    public function pagesAreDeliveredAsBefore(): void
    {
        self::assertSame(200, $this->request('http://localhost/_api/headless_pages/1')->getStatusCode());
    }
}
