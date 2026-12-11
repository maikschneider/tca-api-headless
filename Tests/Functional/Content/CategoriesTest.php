<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Categories of pages and content elements (Fixtures/Categories): page 7100
 * of the site "main" and its text elements, translated into German (strict)
 * and French (free). The categories form the tree Topics > Music > Jazz, with
 * Sport, a hidden and a scheduled category beside it; Sport and the hidden
 * one have no German translation.
 */
final class CategoriesTest extends AbstractApiTestCase
{
    private const PAGE = '/_api/headless_pages/7100';

    private const TOPICS = ['@type' => 'HeadlessCategory', 'uid' => 7100, 'title' => 'Topics', 'parent' => null];
    private const MUSIC = ['@type' => 'HeadlessCategory', 'uid' => 7101, 'title' => 'Music', 'parent' => self::TOPICS];
    private const JAZZ = ['@type' => 'HeadlessCategory', 'uid' => 7102, 'title' => 'Jazz', 'parent' => self::MUSIC];

    protected function setUp(): void
    {
        parent::setUp();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Categories/categories.csv');
    }

    #[Test]
    public function pagesAndContentCarryTheirCategoriesInTheOrderOfTheRecord(): void
    {
        $page = $this->page('http://localhost' . self::PAGE);

        self::assertSame(['Sport', 'Music'], array_column($page['categories'], 'title'));
        self::assertSame([['Tagged', ['Jazz', 'Music']], ['Untagged', []]], self::contentCategories($page));
    }

    #[Test]
    public function aCategoryCarriesItsParentsInTheirOrderUpToTheRoot(): void
    {
        $page = $this->page('http://localhost' . self::PAGE);

        self::assertSame([self::JAZZ, self::MUSIC], $page['regions']['main'][0]['categories']);
    }

    #[Test]
    public function hiddenAndScheduledCategoriesAreLeftOut(): void
    {
        $page = $this->page('http://localhost' . self::PAGE);
        self::assertSame(['Sport', 'Music'], array_column($page['categories'], 'title'));
        self::assertSame(['Jazz', 'Music'], self::contentCategories($page)[0][1]);

        $this->moveClockTo(1924992000);

        $page = $this->page('http://localhost' . self::PAGE);
        self::assertSame(['Sport', 'Music', 'Scheduled'], array_column($page['categories'], 'title'));
        self::assertSame(['Jazz', 'Scheduled', 'Music'], self::contentCategories($page)[0][1]);
    }

    #[Test]
    public function aHiddenParentEndsTheHierarchy(): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_category')->update('sys_category', ['hidden' => 1], ['uid' => 7100]);

        $music = $this->page('http://localhost' . self::PAGE)['regions']['main'][0]['categories'][1];

        self::assertSame(['@type' => 'HeadlessCategory', 'uid' => 7101, 'title' => 'Music', 'parent' => null], $music);
    }

    #[Test]
    public function aTranslationCarriesTheCategoriesOfItsOriginalInTheRequestLanguage(): void
    {
        $page = $this->page('http://localhost/de' . self::PAGE);

        // Sport has no German translation, the language has no fallback.
        self::assertSame(['Musik'], array_column($page['categories'], 'title'));
        self::assertSame([['Verschlagwortet', ['Jazz', 'Musik']]], self::contentCategories($page));
        self::assertSame(
            ['@type' => 'HeadlessCategory', 'uid' => 7101, 'title' => 'Musik', 'parent' => ['@type' => 'HeadlessCategory', 'uid' => 7100, 'title' => 'Themen', 'parent' => null]],
            $page['regions']['main'][0]['categories'][1],
        );
    }

    #[Test]
    public function contentOfAFreeModeLanguageCarriesItsOwnCategories(): void
    {
        $page = $this->page('http://localhost/fr' . self::PAGE);

        self::assertSame([['Étiqueté', ['Musique']]], self::contentCategories($page));
    }

    #[Test]
    public function onlyTheTitleAndTheParentOfACategoryAreDescribedAndSent(): void
    {
        $document = $this->openApiDocument('main');
        $schemas = $document['components']['schemas'];

        foreach ([$schemas['HeadlessPagesRead'], $schemas['HeadlessContentTextRead']] as $schema) {
            $category = $schema['properties']['categories']['items'];
            self::assertSame(['@type', 'uid', 'title', 'parent'], array_keys($category['properties']));
            self::assertSame('HeadlessCategory', $category['properties']['@type']['example']);
        }
        self::assertArrayNotHasKey('/_api/headless_categories', $document['paths']);
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://localhost' . self::PAGE));
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://localhost/de' . self::PAGE));
        self::assertSame(405, $this->request('http://localhost/_api/headless_categories/7100')->getStatusCode());
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $url): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response);
    }

    /**
     * @param array<string, mixed> $page
     * @return list<array{mixed, list<mixed>}> header and category titles of each content element
     */
    private static function contentCategories(array $page): array
    {
        return array_values(array_map(
            static fn (array $content): array => [$content['header'], array_column($content['categories'], 'title')],
            $page['regions']['main'],
        ));
    }
}
