<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Preview requests (header X-TCA-API-Preview) of an admin's backend session,
 * fixture Preview/preview.csv: page 1700 with live, hidden, scheduled and
 * expired content, a hidden fallback type, and in workspace 1 a changed title,
 * changed and new content; hidden page 1701; page 1703 below the scheduled
 * page 1702, which extends to subpages; page 1704 new in workspace 1.
 */
final class PreviewTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'workspaces'];

    private const ADMIN = 1700;

    private const WORKSPACE = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Preview/preview.csv');
        // Before the starttime 2030-01-01 of the scheduled page and content.
        $this->moveClockTo(1893456000 - 86400);
    }

    #[Test]
    public function liveResponsesLeaveHiddenScheduledAndWorkspaceRecordsOut(): void
    {
        $page = $this->json($this->request('http://localhost/_api/headless_pages/1700'));

        self::assertSame('Preview', $page['title']);
        self::assertSame(['Live'], $this->headers($page, 'main'));
        self::assertArrayNotHasKey('previewState', $page);
        self::assertArrayNotHasKey('previewState', $page['regions']['main'][0]);
        foreach ([1701, 1703, 1704] as $uid) {
            self::assertSame(404, $this->request('http://localhost/_api/headless_pages/' . $uid)->getStatusCode());
        }
    }

    #[Test]
    public function aBackendSessionWithoutThePreviewHeaderReadsLive(): void
    {
        $context = (new InternalRequestContext())->withBackendUserId(self::ADMIN)->withWorkspaceId(self::WORKSPACE);
        $page = $this->json($this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_pages/1700'), $context));

        self::assertSame('Preview', $page['title']);
        self::assertSame(['Live'], $this->headers($page, 'main'));
        self::assertSame(404, $this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_pages/1701'), $context)->getStatusCode());
    }

    #[Test]
    public function thePreviewHeaderWithoutBackendUserIsForbidden(): void
    {
        $response = $this->executeFrontendSubRequest((new InternalRequest('http://localhost/_api/headless_pages/1700'))->withAddedHeader('X-TCA-API-Preview', '1'));

        self::assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function aPreviewShowsHiddenAndScheduledContentWithItsState(): void
    {
        $page = $this->json($this->preview('http://localhost/_api/headless_pages/1700'));

        self::assertSame(['Live', 'Hidden', 'Scheduled', 'Expired', 'Hidden fallback'], $this->headers($page, 'main'));
        self::assertSame('live', $page['previewState']['versionState']);
        [$live, $hidden, $scheduled, $expired, $fallback] = $page['regions']['main'];
        self::assertFalse($live['previewState']['hidden']);
        self::assertTrue($hidden['previewState']['hidden']);
        self::assertNotNull($scheduled['previewState']['starttime']);
        self::assertNotNull($expired['previewState']['endtime']);
        self::assertSame(['uid' => 1704, 'CType' => 'div', 'header' => 'Hidden fallback'], array_diff_key($fallback, ['previewState' => true]));
        self::assertTrue($fallback['previewState']['hidden']);
    }

    #[Test]
    public function aPreviewShowsAHiddenPage(): void
    {
        $response = $this->preview('http://localhost/_api/headless_pages/1701');
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $page = $this->json($response);

        self::assertTrue($page['previewState']['hidden']);
        self::assertSame(['On the hidden page'], $this->headers($page, 'main'));
    }

    #[Test]
    public function aPreviewShowsAPageBelowAScheduledAncestor(): void
    {
        $response = $this->preview('http://localhost/_api/headless_pages/1703');
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $page = $this->json($response);

        self::assertSame(['Below the scheduled section'], $this->headers($page, 'main'));
        self::assertSame([1, 1702, 1703], array_column($page['breadcrumbs'], 'uid'));
    }

    #[Test]
    public function aPreviewLooksUpTheHiddenPageOfAPath(): void
    {
        $url = 'http://localhost/_api/headless_pages?path=' . rawurlencode('/scheduled-section/below');

        self::assertSame([], $this->json($this->request($url))['hydra:member']);
        self::assertSame([1703], array_column($this->json($this->preview($url))['hydra:member'], 'uid'));
    }

    #[Test]
    public function aPreviewInAWorkspaceShowsItsVersions(): void
    {
        $page = $this->json($this->preview('http://localhost/_api/headless_pages/1700', self::WORKSPACE));

        self::assertSame('Preview draft', $page['title']);
        self::assertSame('changed', $page['previewState']['versionState']);
        self::assertSame(['Live changed in workspace', 'Hidden', 'Scheduled', 'Expired', 'Hidden fallback', 'New in workspace'], $this->headers($page, 'main'));
        self::assertSame(['changed', 'new'], [$page['regions']['main'][0]['previewState']['versionState'], $page['regions']['main'][5]['previewState']['versionState']]);

        $response = $this->preview('http://localhost/_api/headless_pages/1704', self::WORKSPACE);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('new', $this->json($response)['previewState']['versionState']);
    }

    #[Test]
    public function aPreviewServesAPageInTheLanguageOfAHiddenOrWorkspaceTranslation(): void
    {
        // French has no fallback, German is strict.
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->insert('pages', ['uid' => 1720, 'pid' => 1, 'title' => 'Aperçu', 'slug' => '/apercu', 'doktype' => 1, 'sys_language_uid' => 2, 'l10n_parent' => 1700, 'hidden' => 1]);
        $pages->insert('pages', ['uid' => 1721, 'pid' => 1, 'title' => 'Vorschau', 'slug' => '/vorschau', 'doktype' => 1, 'sys_language_uid' => 1, 'l10n_parent' => 1700, 't3ver_wsid' => self::WORKSPACE, 't3ver_state' => 1]);

        self::assertSame(404, $this->request('http://localhost/fr/_api/headless_pages/1700')->getStatusCode());
        self::assertSame('Aperçu', $this->json($this->preview('http://localhost/fr/_api/headless_pages/1700'))['title']);
        self::assertSame(404, $this->preview('http://localhost/de/_api/headless_pages/1700')->getStatusCode());
        self::assertSame('Vorschau', $this->json($this->preview('http://localhost/de/_api/headless_pages/1700', self::WORKSPACE))['title']);
    }

    #[Test]
    public function aPreviewOutsideAWorkspaceLeavesItsVersionsOut(): void
    {
        $page = $this->json($this->preview('http://localhost/_api/headless_pages/1700'));

        self::assertSame('Preview', $page['title']);
        self::assertSame(404, $this->preview('http://localhost/_api/headless_pages/1704')->getStatusCode());
    }

    #[Test]
    public function aPreviewOfTheNavigationContainsHiddenPages(): void
    {
        $live = $this->json($this->request('http://localhost/_api/headless_navigation/1'));
        $preview = $this->json($this->preview('http://localhost/_api/headless_navigation/1'));

        self::assertNotContains(1701, array_column($live['children'], 'uid'));
        $hidden = array_values(array_filter($preview['children'], static fn (array $child): bool => $child['uid'] === 1701));
        self::assertCount(1, $hidden);
        self::assertTrue($hidden[0]['previewState']['hidden']);
    }

    private function preview(string $url, int $workspace = 0): ResponseInterface
    {
        $context = (new InternalRequestContext())->withBackendUserId(self::ADMIN)->withWorkspaceId($workspace);

        return $this->executeFrontendSubRequest((new InternalRequest($url))->withAddedHeader('X-TCA-API-Preview', '1'), $context);
    }

    /**
     * @param array<string, mixed> $page
     * @return list<string>
     */
    private function headers(array $page, string $region): array
    {
        return array_column($page['regions'][$region] ?? [], 'header');
    }
}
