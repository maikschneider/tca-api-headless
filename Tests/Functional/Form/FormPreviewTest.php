<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use MaikSchneider\TcaApiHeadless\Form\InteractionStore;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Previews of forms (header X-TCA-API-Preview) of an admin's backend
 * session, fixture Preview/forms.csv: the four pages of the application form
 * (tt_content 1620, its third page disabled), the hidden contact form 1604,
 * contact form 1750 on hidden page 1750 and, in workspace 1, the contact form
 * 1600 changed to the application form and the new application form 1752;
 * form 1753 with a Honeypot element and a variant enabling the native honeypot.
 */
final class FormPreviewTest extends AbstractFormTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'workspaces'];

    private const ADMIN = 1750;

    private const EDITOR = 1751;

    private const WORKSPACE = 1;

    private const QUARANTINE = 'typo3temp/var/form-quarantine/forms/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Preview/forms.csv');
    }

    #[Test]
    public function aPreviewRendersEveryPageOfTheFormWithoutEffects(): void
    {
        $document = $this->openApiDocument('main');
        $steps = [];
        foreach ([0, 1, 2, 3] as $page) {
            $response = $this->preview('http://localhost/_api/headless_forms/1620?page=' . $page);
            $this->assertMatchesSchema($document, 'HeadlessFormsPreview', $response);
            self::assertNotCached($response);
            self::assertSame([], $response->getHeader('Set-Cookie'), 'no session');
            $preview = $this->json($response);
            self::assertSame(['preview', 4, null], [$preview['status'], $preview['pageCount'], $preview['definition']['honeypot']]);
            self::assertArrayNotHasKey('state', $preview);
            $steps[] = [$preview['definition']['step']['id'], array_column($preview['actions'], 'action')];
        }

        self::assertSame([
            ['step-person', ['next']],
            ['step-place', ['back', 'next']],
            ['step-skipped', ['back', 'next']],
            ['step-message', ['back', 'submit']],
        ], $steps, 'every page, also one a variant or option disables, like the form editor');
        self::assertSame(['name' => null], $this->json($this->preview('http://localhost/_api/headless_forms/1620'))['values'], 'the first page by default');
        self::assertSame(0, $this->rows(InteractionStore::INTERACTIONS), 'no interaction');
        self::assertSame(0, $this->rows(self::SUBMISSIONS));
        self::assertSame([], $this->mails());
    }

    #[Test]
    public function aPreviewHasNoPageBeyondTheLastAndOnlyIndexes(): void
    {
        $response = $this->preview('http://localhost/_api/headless_forms/1620?page=4');
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsError', $response, 404);
        self::assertSame('page_not_found', $this->json($response)['code']);
        foreach (['-1', '01', '1.0', 'x', '1%0A', 'page[]=1'] as $page) {
            $url = str_contains($page, '=') ? 'http://localhost/_api/headless_forms/1620?' . $page : 'http://localhost/_api/headless_forms/1620?page=' . $page;
            self::assertSame('invalid_request', $this->uncachedPreview($url, 400)['code'], $page);
        }
        self::assertSame(0, $this->rows(InteractionStore::INTERACTIONS));
    }

    #[Test]
    public function hooksAndListenersSeeAPreviewByItsPreviewMode(): void
    {
        self::assertSame('Marker [bR]', $this->begin(1605)['definition']['label']);
        self::assertSame('Marker [bR] [preview]', $this->json($this->preview('http://localhost/_api/headless_forms/1605'))['definition']['label']);
    }

    #[Test]
    public function aPreviewHasNoHoneypotAndNoSession(): void
    {
        self::assertNotNull($this->begin(1753)['definition']['honeypot'], 'live');

        $response = $this->preview('http://localhost/_api/headless_forms/1753');
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame([], $response->getHeader('Set-Cookie'));
        $preview = $this->json($response);
        self::assertNull($preview['definition']['honeypot'], 'neither the honeypot of the definition nor that of a variant');
        self::assertSame(['name'], array_column($preview['definition']['elements'], 'id'));

        // TYPO3 13 would keep the name of its honeypot in the data of a logged-in frontend user.
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        foreach ([1620, 1753] as $uid) {
            self::assertSame(200, $this->preview('http://localhost/_api/headless_forms/' . $uid, 0, self::ADMIN, 1)->getStatusCode());
        }
        self::assertEmpty($this->connection('fe_users')->select(['uc'], 'fe_users', ['uid' => 1])->fetchOne(), 'nothing in the data of the frontend user');
    }

    #[Test]
    public function aLiveRequestIgnoresThePageAndBeginsAnInteraction(): void
    {
        $live = $this->json($this->request('http://localhost/_api/headless_forms/1620?page=2'));

        self::assertSame(['active', 'step-person'], [$live['status'], $live['definition']['step']['id']]);
        self::assertSame(1, $this->rows(InteractionStore::INTERACTIONS));
    }

    #[Test]
    public function aPreviewNeedsAnAdministrator(): void
    {
        $anonymous = $this->executeFrontendSubRequest((new InternalRequest('http://localhost/_api/headless_forms/1600'))->withAddedHeader('X-TCA-API-Preview', '1'));
        self::assertSame(403, $anonymous->getStatusCode());
        self::assertSame(403, $this->preview('http://localhost/_api/headless_forms/1600', 0, self::EDITOR)->getStatusCode(), 'the forms resource reads the whole tt_content table');

        $session = (new InternalRequestContext())->withBackendUserId(self::ADMIN);
        $live = $this->json($this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_forms/1600'), $session));
        self::assertSame('active', $live['status'], 'a backend session without the header is live');
        self::assertSame(1, $this->rows(InteractionStore::INTERACTIONS));
    }

    #[Test]
    public function aPreviewShowsHiddenFormsAndFormsOnHiddenPages(): void
    {
        foreach ([1604, 1750] as $uid) {
            self::assertSame(404, $this->request('http://localhost/_api/headless_forms/' . $uid)->getStatusCode(), 'live');
            $response = $this->preview('http://localhost/_api/headless_forms/' . $uid);
            self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
            self::assertSame('contact', $this->json($response)['definition']['id']);
        }
        self::assertSame(0, $this->rows(InteractionStore::INTERACTIONS));
    }

    #[Test]
    public function aPreviewInAWorkspaceShowsTheFormsOfItsVersions(): void
    {
        self::assertSame('contact', $this->json($this->preview('http://localhost/_api/headless_forms/1600'))['definition']['id'], 'outside the workspace');
        self::assertSame(404, $this->preview('http://localhost/_api/headless_forms/1752')->getStatusCode());

        $changed = $this->json($this->preview('http://localhost/_api/headless_forms/1600?page=3', self::WORKSPACE));
        self::assertSame(['probe-steps', 'step-message'], [$changed['definition']['id'], $changed['definition']['step']['id']]);
        $new = $this->preview('http://localhost/_api/headless_forms/1752', self::WORKSPACE);
        self::assertSame(200, $new->getStatusCode(), (string)$new->getBody());
        self::assertSame('probe-steps', $this->json($new)['definition']['id']);

        self::assertSame('contact', $this->begin(1600)['definition']['id'], 'live');
    }

    #[Test]
    public function aPreviewOfUploadFieldsHoldsNoFilesAndNeedsTheQuarantineLikeTheLiveForm(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/sys_file_storage.csv');
        $this->uncachedPreview('http://localhost/_api/headless_forms/1696', 501);
        self::assertSame(501, $this->request('http://localhost/_api/headless_forms/1696')->getStatusCode());

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Uploads/sys_file_storage.csv');
        $quarantine = Environment::getPublicPath() . '/' . self::QUARANTINE;
        GeneralUtility::rmdir($quarantine, true);
        GeneralUtility::mkdir_deep($quarantine);
        $response = $this->preview('http://localhost/_api/headless_forms/1696');
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsPreview', $response);

        self::assertSame(['name' => null, 'document' => [], 'photo' => []], $this->json($response)['values']);
        self::assertSame([], array_values(array_diff((array)scandir($quarantine), ['.', '..'])), 'no folder in the quarantine');
        self::assertSame(0, $this->rows(InteractionStore::INTERACTIONS));
    }

    private function preview(string $url, int $workspace = 0, int $user = self::ADMIN, ?int $frontendUser = null): ResponseInterface
    {
        $context = (new InternalRequestContext())->withBackendUserId($user)->withWorkspaceId($workspace);
        if ($frontendUser !== null) {
            $context = $context->withFrontendUserId($frontendUser);
        }

        return $this->executeFrontendSubRequest((new InternalRequest($url))->withAddedHeader('X-TCA-API-Preview', '1'), $context);
    }

    /**
     * @return array<string, mixed>
     */
    private function uncachedPreview(string $url, int $status): array
    {
        $response = $this->preview($url);
        self::assertSame($status, $response->getStatusCode(), (string)$response->getBody());
        self::assertNotCached($response);

        return $this->json($response);
    }

    /**
     * TYPO3 13 replaces the Cache-Control of responses to a backend session
     * with "no-cache, no-store", TYPO3 14 keeps TCA API's "private, no-store".
     */
    private static function assertNotCached(ResponseInterface $response): void
    {
        self::assertContains('no-store', array_map(trim(...), explode(',', $response->getHeaderLine('Cache-Control'))));
    }
}
