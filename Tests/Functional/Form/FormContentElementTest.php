<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * Content elements in the callback request form (tt_content 1668): its
 * ContentElement elements and Confirmation finishers show content of the
 * snippets page (1606) composed like page content. The probe forms 1690 and
 * 1691 show themselves.
 */
final class FormContentElementTest extends AbstractFormTestCase
{
    // Copied for every test instead of linked, so a test can change the settings of a site.
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        // The instance is reused for every test: undo the settings an earlier test wrote.
        $this->writeMainSettings((string)file_get_contents(__DIR__ . '/../Fixtures/Sites/main/settings.yaml'));
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/tt_content_form_content.csv');
    }

    #[Test]
    public function aContentElementIsComposedLikeThePageShowsIt(): void
    {
        $response = $this->request('http://localhost/_api/headless_forms/1668');
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsInteraction', $response);
        $privacy = $this->uncached($response, 200)['definition']['elements'][0];

        self::assertSame(['id' => 'privacy', 'type' => 'ContentElement', 'label' => 'Privacy', 'description' => null], array_diff_key($privacy, ['content' => true]));
        self::assertSame($this->pageContent('http://localhost/_api/headless_pages/1606')[1670], $privacy['content']);
        self::assertSame('Privacy', $privacy['content']['header']);
    }

    #[Test]
    public function contentTheVisitorMayNotSeeIsLeftOut(): void
    {
        $contents = $this->contents($this->begin(1668)['definition']['elements']);

        self::assertNull($contents['hidden'], 'hidden');
        self::assertNull($contents['member-page'], 'on a page of a frontend user group');
        self::assertNull($contents['member-note'], 'of a frontend user group');
        self::assertNull($contents['plugin'], 'of a type the site does not deliver');
        self::assertNull($contents['none'], 'without a content element');
        self::assertSame(['uid' => 1675, 'CType' => 'div', 'header' => 'Divider'], $contents['divider'], 'a fallback type of the site');
    }

    #[Test]
    public function aMemberSeesTheContentOfTheirGroup(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $response = $this->executeFrontendSubRequest(new InternalRequest('http://localhost/_api/headless_forms/1668'), (new InternalRequestContext())->withFrontendUserId(1));
        $contents = $this->contents($this->uncached($response, 200)['definition']['elements']);

        self::assertSame('Note on a member page', $contents['member-page']['header'] ?? null);
        self::assertSame('Member note', $contents['member-note']['header'] ?? null);
    }

    #[Test]
    public function theContentIsThatOfTheRequestLanguage(): void
    {
        $contents = $this->contents($this->begin(1668, 'http://localhost/de')['definition']['elements']);

        self::assertSame('Datenschutz', $contents['privacy']['header'] ?? null);
        self::assertSame($this->pageContent('http://localhost/de/_api/headless_pages/1606')[1670], $contents['privacy']);
        self::assertNull($contents['divider'], 'untranslated, strict language');
    }

    #[Test]
    public function theFormIsNeverPartOfItsOwnContent(): void
    {
        $contents = $this->contents($this->begin(1668)['definition']['elements']);
        $shortcut = $contents['shortcut'];
        self::assertIsArray($shortcut);

        // The shortcut on the page shows the privacy note and the form; in the form it leaves the form out.
        self::assertSame([1670, 1668], array_column($this->pageContent('http://localhost/_api/headless_pages/1606')[1676]['records'], 'uid'));
        self::assertSame([1670], array_column($shortcut['records'], 'uid'));
    }

    #[Test]
    public function noTranslationOfTheFormIsPartOfItsOwnContent(): void
    {
        // The feedback form (1692) shows its German translation (1694), directly and through a shortcut; French content is read as it is (free mode).
        $contents = $this->contents($this->begin(1692, 'http://localhost/fr')['definition']['elements']);
        $shortcut = $contents['shortcut'];
        self::assertIsArray($shortcut);

        self::assertNull($contents['translation']);
        self::assertSame([], $shortcut['records']);
    }

    #[Test]
    public function aFreeModePageListsItsFormByTheUidOfItsOwnContentElement(): void
    {
        // In free mode, the page lists the French content element as it is (1693), not the form it translates (1692).
        self::assertSame([1693], array_keys($this->pageContent('http://localhost/fr/_api/headless_pages/1606')));
        self::assertEquals($this->begin(1692, 'http://localhost/fr')['definition']['elements'], $this->begin(1693, 'http://localhost/fr')['definition']['elements']);

        // Only in its own language.
        self::assertSame(404, $this->request('http://localhost/_api/headless_forms/1693')->getStatusCode());
        self::assertSame(404, $this->request('http://localhost/de/_api/headless_forms/1693')->getStatusCode());
        self::assertSame(404, $this->request('http://localhost/es/_api/headless_forms/1693')->getStatusCode());
    }

    #[Test]
    public function nestingIsBoundedLikeThatOfShortcuts(): void
    {
        $chain = $this->contents($this->begin(1668)['definition']['elements'])['chain'];
        self::assertIsArray($chain);

        // Shown in the form, the first shortcut is nested in one already.
        self::assertSame(1682, $chain['records'][0]['uid']);
        self::assertSame(1683, $chain['records'][0]['records'][0]['uid']);
        self::assertSame([], $chain['records'][0]['records'][0]['records']);
    }

    #[Test]
    public function aFormShowingItselfIsRejectedBeforeAnythingRuns(): void
    {
        foreach ([1690, 1691] as $uid) {
            $response = $this->request('http://localhost/_api/headless_forms/' . $uid);
            self::assertSame('unsupported_form_configuration', $this->uncached($response, 501)['code'], (string)$uid);
        }
    }

    #[Test]
    public function aConfirmationShowsItsContentElementInsteadOfTheMessage(): void
    {
        $response = $this->submit($this->begin(1668), ['name' => 'Jane']);
        $this->assertMatchesSchema($this->openApiDocument('main'), 'HeadlessFormsCompleted', $response);
        $completion = $this->uncached($response, 200)['completion'];

        self::assertSame('Request received.', self::plain($completion['message']));
        // The confirmation of the hidden content element is left out.
        self::assertSame([$this->pageContent('http://localhost/_api/headless_pages/1606')[1678]], $completion['content']);
    }

    #[Test]
    public function theConfirmationContentIsThatOfTheRequestLanguage(): void
    {
        $response = $this->submit($this->begin(1668, 'http://localhost/de'), ['name' => 'Jane'], null, [], 'http://localhost/de');

        self::assertSame(['Danke'], array_column($this->uncached($response, 200)['completion']['content'], 'header'));
    }

    #[Test]
    public function aConfirmationWhoseContentFailsEndsTheInteraction(): void
    {
        $begun = $this->begin(1668);
        // A content type the catalog doesn't describe makes reading content fail.
        $this->writeMainSettings(str_replace("tca_api_headless:\n", "tca_api_headless:\n  contentTypes:\n    - unknown\n", (string)file_get_contents(__DIR__ . '/../Fixtures/Sites/main/settings.yaml')));

        $failed = $this->uncached($this->submit($begun, ['name' => 'Jane']), 500);
        self::assertSame(['failed', 'internal_error', 'unknown'], [$failed['status'], $failed['code'], $failed['outcome']]);
        self::assertSame($failed, $this->uncached($this->resume(1668, $begun['state']), 500));
    }

    private function writeMainSettings(string $yaml): void
    {
        file_put_contents($this->instancePath . '/typo3conf/sites/main/settings.yaml', $yaml);
        // The site configuration of an earlier request is cached.
        $this->get(CacheManager::class)->getCache('core')->flush();
    }

    /**
     * @param list<array<string, mixed>> $elements
     * @return array<string, array<string, mixed>|null> the content of each ContentElement element by id
     */
    private function contents(array $elements): array
    {
        $contents = [];
        foreach ($elements as $element) {
            if ($element['type'] === 'ContentElement') {
                $contents[$element['id']] = $element['content'];
            }
        }

        return $contents;
    }

    /**
     * @return array<int, array<string, mixed>> the content elements of a page by uid
     */
    private function pageContent(string $url): array
    {
        $contents = [];
        foreach ($this->json($this->request($url))['regions'] as $region) {
            foreach ($region as $content) {
                $contents[$content['uid']] = $content;
            }
        }

        return $contents;
    }
}
