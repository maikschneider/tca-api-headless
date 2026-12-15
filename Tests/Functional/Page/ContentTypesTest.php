<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * Page 900 of Fixtures/pages_ctypes.csv with the content of
 * Fixtures/tt_content_ctypes.csv: html, textpic, a header with header and
 * appearance fields, and shortcuts to the content of the storage pages
 * 901 (visible), 902 (hidden), 903 (members only), 905 (below a section for
 * members), 907 (below a hidden section), 908 (public, translation for members)
 * and 909 (for members, public translation).
 */
final class ContentTypesTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_ctypes', 'tt_content_ctypes', 'sys_file_storage', 'sys_file', 'sys_file_reference_ctypes', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function htmlIsSentAsEnteredWithoutEscaping(): void
    {
        $html = $this->content(900);

        self::assertSame('html', $html['CType']);
        self::assertSame('<div class="embed"><script>track()</script></div>', $html['bodytext']);
    }

    #[Test]
    public function textpicSendsPortableTextAndItsImages(): void
    {
        $textpic = $this->content(901);

        self::assertSame('Picture text', $textpic['bodytext'][0]['children'][0]['text']);
        self::assertSame(['og-image.png', 'landscape.jpg'], array_column($textpic['image'], 'name'));
    }

    #[Test]
    public function headerAndAppearanceFieldsAreSent(): void
    {
        $header = $this->content(902);

        self::assertSame([
            'header_layout' => 2,
            'header_position' => 'center',
            'header_link' => ['href' => 'http://localhost/about', 'target' => '_blank', 'title' => null],
            'subheader' => 'Below the header',
            'layout' => 1,
            'frame_class' => 'ruler-before',
            'space_before_class' => 'small',
            'space_after_class' => 'large',
        ], array_intersect_key($header, array_flip(['subheader', 'header_layout', 'header_position', 'header_link', 'layout', 'frame_class', 'space_before_class', 'space_after_class'])));
    }

    #[Test]
    public function aTypeWithoutHeaderFieldsInItsFormSendsOnlyItsAppearance(): void
    {
        $html = $this->content(900);

        self::assertArrayNotHasKey('subheader', $html);
        self::assertArrayNotHasKey('header_link', $html);
        self::assertSame('default', $html['frame_class']);
    }

    #[Test]
    public function aShortcutSendsTheRecordsAVisitorMaySeeInTheOrderOfItsField(): void
    {
        $shortcut = $this->content(903);

        self::assertSame(
            [[916, 'div', 'Listed fallback type'], [910, 'text', 'Shared text'], [922, 'header', 'Translated for members']],
            self::summary($shortcut['records']),
        );
        self::assertSame(['uid' => 916, 'CType' => 'div', 'header' => 'Listed fallback type'], $shortcut['records'][0]);
        self::assertSame('Shared', $shortcut['records'][1]['bodytext'][0]['children'][0]['text']);
        self::assertArrayNotHasKey('@id', $shortcut['records'][1]);
    }

    #[Test]
    public function aShortcutSendsRecordsOfAFrontendUserGroupOnlyToItsMembers(): void
    {
        self::assertSame(
            [[916, 'div', 'Listed fallback type'], [910, 'text', 'Shared text'], [913, 'header', 'On a members page'], [914, 'header', 'Shared with members'], [918, 'header', 'Below a members section'], [922, 'header', 'Translated for members'], [923, 'header', 'In a members folder']],
            self::summary($this->content(903, frontendUser: 1)['records']),
        );
        self::assertSame(
            [[916, 'div', 'Listed fallback type'], [910, 'text', 'Shared text'], [922, 'header', 'Translated for members']],
            self::summary($this->content(903, frontendUser: 2)['records']),
        );
    }

    #[Test]
    public function aShortcutSendsItsRecordsInTheRequestLanguage(): void
    {
        $page = $this->page('http://localhost/de/_api/headless_pages/900');

        self::assertSame([[903, 'shortcut', 'Geteilt']], self::summary($page['regions']['main']));
        self::assertSame([[910, 'text', 'Geteilter Text']], self::summary($page['regions']['main'][0]['records']));
    }

    #[Test]
    public function aShortcutSendsRecordsOfAPageThatIsForMembersInEitherLanguageOnlyToMembers(): void
    {
        $records = $this->page('http://localhost/de/_api/headless_pages/900', 1)['regions']['main'][0]['records'];

        self::assertSame(
            [[910, 'text', 'Geteilter Text'], [922, 'header', 'Übersetzt für Mitglieder'], [923, 'header', 'In einem Mitgliederordner']],
            self::summary($records),
        );
    }

    #[Test]
    public function aShortcutNeitherContainsItselfNorAShortcutItIsNestedIn(): void
    {
        $inner = $this->content(904)['records'];

        self::assertSame([[920, 'shortcut', 'Inner shortcut']], self::summary($inner));
        self::assertSame([[921, 'header', 'Inside the inner shortcut']], self::summary($inner[0]['records']));
    }

    #[Test]
    public function shortcutsBelowTheDepthCapHaveNoRecords(): void
    {
        $level2 = $this->content(905)['records'][0];
        $level3 = $level2['records'][0];
        $level4 = $level3['records'][0];

        self::assertSame([931, 'shortcut', 'Level 3'], [$level3['uid'], $level3['CType'], $level3['header']]);
        self::assertSame([932, 'shortcut', 'Level 4'], [$level4['uid'], $level4['CType'], $level4['header']]);
        self::assertSame([], $level4['records']);
    }

    #[Test]
    public function theNewTypesArePartOfTheContentUnion(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];
        $mapping = $schemas['HeadlessContentRead']['discriminator']['mapping'];

        foreach (['html' => 'Html', 'shortcut' => 'Shortcut', 'textpic' => 'Textpic'] as $cType => $name) {
            self::assertSame('#/components/schemas/HeadlessContent' . $name . 'Read', $mapping[$cType]);
            self::assertContains(['$ref' => $mapping[$cType]], $schemas['HeadlessContentRead']['oneOf']);
        }
        self::assertSame(['$ref' => '#/components/schemas/HeadlessHtml'], $schemas['HeadlessContentHtmlRead']['properties']['bodytext']);
        self::assertSame('string', $schemas['HeadlessHtml']['type']);
        self::assertSame(['$ref' => '#/components/schemas/PortableText'], $schemas['HeadlessContentTextpicRead']['properties']['bodytext']);
        self::assertSame(
            ['oneOf' => [['$ref' => '#/components/schemas/HeadlessContentRead'], ['$ref' => '#/components/schemas/HeadlessContentFallbackRead']]],
            $schemas['HeadlessContentShortcutRead']['properties']['records']['items'],
        );
        self::assertContains('records', $schemas['HeadlessContentShortcutRead']['required']);
    }

    #[Test]
    public function headerAndAppearanceFieldsAreTypedOnTheTypesThatHaveThem(): void
    {
        $schemas = $this->openApiDocument('main')['components']['schemas'];
        $appearance = ['layout', 'frame_class', 'space_before_class', 'space_after_class'];
        $header = ['subheader', 'header_layout', 'header_position', 'header_link'];

        foreach (['Text', 'Textmedia', 'Textpic', 'Image', 'Header', 'Bullets', 'Table', 'Uploads'] as $name) {
            $properties = $schemas['HeadlessContent' . $name . 'Read']['properties'];
            self::assertSame([], array_diff([...$header, ...$appearance], array_keys($properties)), $name);
        }
        foreach (['Html', 'Shortcut'] as $name) {
            $properties = $schemas['HeadlessContent' . $name . 'Read']['properties'];
            self::assertSame([], array_diff($appearance, array_keys($properties)), $name);
            self::assertSame([], array_intersect($header, array_keys($properties)), $name);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function content(int $uid, ?int $frontendUser = null): array
    {
        foreach ($this->page('http://localhost/_api/headless_pages/900', $frontendUser)['regions']['main'] as $content) {
            if ($content['uid'] === $uid) {
                return $content;
            }
        }
        self::fail('Content element ' . $uid . ' not found');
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

    /**
     * @param list<array<string, mixed>> $contents
     * @return list<array{mixed, mixed, mixed}>
     */
    private static function summary(array $contents): array
    {
        return array_map(static fn (array $content): array => [$content['uid'], $content['CType'], $content['header']], $contents);
    }
}
