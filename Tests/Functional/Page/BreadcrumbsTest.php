<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * The trail of page 708 of Fixtures/pages_breadcrumbs.csv on the site "main":
 * below it a page hidden in menus, a hidden page, a page for group 1, a
 * scheduled and an expired page, a folder and a spacer. Trail, the page
 * hidden in menus and the destination are translated to German (strict).
 */
final class BreadcrumbsTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_breadcrumbs', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function theTrailLeadsFromTheSiteRootToThePageAndKeepsPagesHiddenInMenus(): void
    {
        self::assertSame([
            ['uid' => 1, 'title' => 'Home', 'nav_title' => '', 'url' => 'http://localhost/', 'doktype' => 1],
            ['uid' => 700, 'title' => 'Trail', 'nav_title' => 'Trail menu', 'url' => 'http://localhost/trail', 'doktype' => 1],
            ['uid' => 701, 'title' => 'Not in menu', 'nav_title' => '', 'url' => 'http://localhost/trail/not-in-menu', 'doktype' => 1],
            ['uid' => 708, 'title' => 'Destination', 'nav_title' => '', 'url' => 'http://localhost/trail/destination', 'doktype' => 1],
        ], $this->breadcrumbs('http://localhost/_api/headless_pages/708'));
    }

    #[Test]
    public function pagesOfTheVisitorsGroupsAreInTheTrail(): void
    {
        self::assertSame(
            [1, 700, 701, 703, 708],
            array_column($this->breadcrumbs('http://localhost/_api/headless_pages/708', 1), 'uid'),
        );
        self::assertSame(
            [1, 700, 701, 708],
            array_column($this->breadcrumbs('http://localhost/_api/headless_pages/708', 2), 'uid'),
        );
    }

    #[Test]
    public function titlesAndUrlsFollowTheRequestLanguage(): void
    {
        // Strict: the untranslated page of group 1 is left out for its members too.
        self::assertSame([
            ['uid' => 1, 'title' => 'Start', 'nav_title' => '', 'url' => 'http://localhost/de/', 'doktype' => 1],
            ['uid' => 700, 'title' => 'Pfad', 'nav_title' => 'Pfad-Menü', 'url' => 'http://localhost/de/pfad', 'doktype' => 1],
            ['uid' => 701, 'title' => 'Nicht im Menü', 'nav_title' => '', 'url' => 'http://localhost/de/pfad/nicht-im-menue', 'doktype' => 1],
            ['uid' => 708, 'title' => 'Ziel', 'nav_title' => '', 'url' => 'http://localhost/de/pfad/ziel', 'doktype' => 1],
        ], $this->breadcrumbs('http://localhost/de/_api/headless_pages/708', 1));
    }

    #[Test]
    public function untranslatedPagesFallBackToTheDefaultLanguage(): void
    {
        // Spanish falls back to the default language; nothing is translated to Spanish.
        self::assertSame([
            ['uid' => 1, 'title' => 'Home', 'nav_title' => '', 'url' => 'http://localhost/es/', 'doktype' => 1],
            ['uid' => 700, 'title' => 'Trail', 'nav_title' => 'Trail menu', 'url' => 'http://localhost/es/trail', 'doktype' => 1],
            ['uid' => 701, 'title' => 'Not in menu', 'nav_title' => '', 'url' => 'http://localhost/es/trail/not-in-menu', 'doktype' => 1],
            ['uid' => 708, 'title' => 'Destination', 'nav_title' => '', 'url' => 'http://localhost/es/trail/destination', 'doktype' => 1],
        ], $this->breadcrumbs('http://localhost/es/_api/headless_pages/708'));
    }

    #[Test]
    public function theTrailOfTheSiteRootIsTheSiteRoot(): void
    {
        self::assertSame([1], array_column($this->breadcrumbs('http://localhost/_api/headless_pages/1'), 'uid'));
    }

    #[Test]
    public function theSchemaOrgBreadcrumbListNamesTheTrailByNavigationTitle(): void
    {
        self::assertSame([
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => 'http://localhost/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'Trail menu', 'item' => 'http://localhost/trail'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Not in menu', 'item' => 'http://localhost/trail/not-in-menu'],
                ['@type' => 'ListItem', 'position' => 4, 'name' => 'Destination', 'item' => 'http://localhost/trail/destination'],
            ],
        ], $this->page('http://localhost/_api/headless_pages/708')['meta']['schema']['breadcrumb']);
    }

    #[Test]
    public function breadcrumbsAreTyped(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];

        self::assertSame(
            ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/HeadlessPagesBreadcrumb']],
            array_diff_key($schemas['HeadlessPagesRead']['properties']['breadcrumbs'], ['description' => true]),
        );
        self::assertSame(['uid', 'title', 'nav_title', 'url', 'doktype'], $schemas['HeadlessPagesBreadcrumb']['required']);
        self::assertFalse($schemas['HeadlessPagesBreadcrumb']['additionalProperties']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function breadcrumbs(string $url, ?int $frontendUser = null): array
    {
        return $this->page($url, $frontendUser)['breadcrumbs'];
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $url, ?int $frontendUser = null): array
    {
        $context = new InternalRequestContext();
        if ($frontendUser !== null) {
            $context = $context->withFrontendUserId($frontendUser);
        }
        $response = $this->executeFrontendSubRequest(new InternalRequest($url), $context);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response);
    }
}
