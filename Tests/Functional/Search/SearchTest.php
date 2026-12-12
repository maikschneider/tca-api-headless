<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Search;

use JsonSchema\Constraints\Constraint;
use JsonSchema\Validator;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * Search of site "main" (root 1) over pages that the frontend indexed while
 * rendering them with indexed_search's config.index_enable: the abstract of
 * each page is its content. Products (8100) with Bicycles (8101, German 8111),
 * Helmets (8102), Member deals (8103, group 1) and Club rides (8104, indexed
 * with route arguments only) below, Service (8110); Other
 * bicycles (8120) belongs to site "other". Every answer is checked against the
 * OpenAPI document.
 */
final class SearchTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'indexed_search'];

    // Copied in setUp() instead, to change the settings of the site in a test.
    protected array $pathsToLinkInTestInstance = [];

    /** @var array<string, mixed>|null */
    private ?array $document = null;

    protected function setUp(): void
    {
        parent::setUp();
        // The test framework removes copied sites after every test.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $this->get(CacheManager::class)->getCache('core')->flush();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_groups.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/fe_users.csv');
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Search/pages_search.csv');
        $this->setUpFrontendRootPage(1, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/search.typoscript']);
        $this->setUpFrontendRootPage(10, ['EXT:tca_api_headless/Tests/Functional/Fixtures/TypoScript/search.typoscript']);
        foreach (['/products', '/products/bicycles', '/products/helmets', '/service', '/de/fahrraeder'] as $path) {
            $this->render('http://localhost' . $path);
        }
        $this->render('http://localhost/products/member-deals', 1);
        $this->render('http://other.localhost/other-bicycles');
        // Another page type, and a page indexed with route arguments only, like a detail view.
        $this->render('http://localhost/products?type=98');
        $this->render('http://localhost/products/club-rides/ride/5');
    }

    #[Test]
    public function findsThePagesOfTheSiteWithTheirFrontendUrls(): void
    {
        $data = $this->search('bicycle');

        self::assertSame('bicycle', $data['query']);
        self::assertSame(['bicycle'], $data['words']);
        self::assertSame(4, $data['totalItems']);
        self::assertSame([1, 10], [$data['page'], $data['itemsPerPage']]);
        self::assertEqualsCanonicalizing([8100, 8101, 8102, 8110], array_column($data['results'], 'uid'));
        $bicycles = $this->resultFor($data, 8101);
        self::assertSame('Bicycles', $bicycles['title']);
        self::assertSame('http://localhost/products/bicycles', $bicycles['url']);
        // The indexed text starts with the title.
        self::assertSame('Bicycles Our bicycle range for city and gravel riding', $bicycles['excerpt']);
        self::assertSame(['uid' => 8100, 'title' => 'Products'], $bicycles['section']);
        self::assertSame(['uid' => 8110, 'title' => 'Service'], $this->resultFor($data, 8110)['section']);
    }

    #[Test]
    public function theExcerptIsPlainTextAroundTheFirstWord(): void
    {
        $text = 'Service Opening hours are Monday to Friday from eight to six and Saturday from nine to one. No appointment is needed for small jobs, and we lend you a bike while you wait for the repair service for bicycles and helmets of all brands. We also advise you on accessories, spare parts, maintenance plans and winter storage. Ask for our yearly plan with free safety checks before the summer holidays.';

        $excerpt = $this->resultFor($this->search('repair'), 8110)['excerpt'];

        self::assertStringStartsWith('…', $excerpt);
        self::assertStringEndsWith('…', $excerpt);
        self::assertStringContainsString('repair service for bicycles', $excerpt);
        self::assertLessThanOrEqual(202, mb_strlen($excerpt));
        // Whole words of the indexed text, starting up to 60 characters before the word.
        $inner = mb_substr($excerpt, 1, -1);
        self::assertStringContainsString(' ' . $inner . ' ', ' ' . $text . ' ');
        self::assertThat(mb_strpos($inner, 'repair'), self::logicalAnd(self::greaterThan(40), self::lessThanOrEqual(60)));
    }

    #[Test]
    public function theUrlCarriesTheArgumentsThePageWasIndexedWith(): void
    {
        $url = $this->resultFor($this->search('calendar'), 8104)['url'];

        self::assertSame('http://localhost/products/club-rides/ride/5', $url);
        self::assertSame(200, $this->executeFrontendSubRequest(new InternalRequest($url))->getStatusCode());
    }

    #[Test]
    public function otherPageTypesAreNotFound(): void
    {
        self::assertSame(0, $this->search('feed')['totalItems']);
    }

    #[Test]
    public function theResultsArePaged(): void
    {
        $pages = [];
        foreach ([1, 2, 3] as $page) {
            $data = $this->search('bicycle', ['itemsPerPage' => '3', 'page' => (string)$page]);
            self::assertSame(4, $data['totalItems']);
            self::assertSame([$page, 3], [$data['page'], $data['itemsPerPage']]);
            $pages[] = array_column($data['results'], 'uid');
        }

        self::assertSame([3, 1, 0], array_map(count(...), $pages));
        self::assertEqualsCanonicalizing([8100, 8101, 8102, 8110], array_merge(...$pages));
        self::assertSame([], $this->search('bicycle', ['itemsPerPage' => '3', 'page' => '9'])['results']);
    }

    #[Test]
    public function aSectionLimitsTheResultsToItsPages(): void
    {
        self::assertEqualsCanonicalizing([8100, 8101, 8102], array_column($this->search('bicycle', ['section' => '8100'])['results'], 'uid'));
        self::assertSame([8110], array_column($this->search('bicycle', ['section' => '8110'])['results'], 'uid'));
        self::assertSame(0, $this->search('bicycle', ['section' => '8101'])['totalItems']);
    }

    #[Test]
    public function operatorsAndPhrasesWorkLikeInThePlugin(): void
    {
        $data = $this->search('bicycle -helmets');
        self::assertSame(['bicycle'], $data['words']);
        self::assertSame([8101], array_column($data['results'], 'uid'));

        $phrase = $this->search('"Gravel Riding"');
        self::assertSame(['gravel riding'], $phrase['words']);
        self::assertSame([8101], array_column($phrase['results'], 'uid'));
        self::assertEqualsCanonicalizing([8101, 8102, 8100, 8110], array_column($this->search('gravel | helmets')['results'], 'uid'));
        self::assertSame(0, $this->search('bicycle gravel helmets')['totalItems']);
    }

    #[Test]
    public function onlyTheFirstWordsCount(): void
    {
        $data = $this->search('one two three four five six seven eight nine ten eleven twelve');

        self::assertSame(['one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'], $data['words']);
        self::assertSame(0, $data['totalItems']);
    }

    #[Test]
    public function pagesOfFrontendUserGroupsAreFoundOnlyByTheirMembers(): void
    {
        self::assertNotContains(8103, array_column($this->search('bicycle')['results'], 'uid'));
        self::assertSame(0, $this->search('exclusive', [], 2)['totalItems']);

        // Like in the plugin, a member finds the pages indexed for the groups of the member.
        $data = $this->search('bicycle', [], 1);
        self::assertSame([8103], array_column($data['results'], 'uid'));
        self::assertSame('http://localhost/products/member-deals', $data['results'][0]['url']);
    }

    #[Test]
    public function theRequestLanguageSearchesItsOwnIndex(): void
    {
        $data = $this->search('fahrrad', [], 0, 'http://localhost/de');
        self::assertSame([8101], array_column($data['results'], 'uid'));
        self::assertSame('Fahrräder', $data['results'][0]['title']);
        self::assertSame('http://localhost/de/fahrraeder', $data['results'][0]['url']);
        // The section page has no German translation: its default title, like a German breadcrumb shows it.
        self::assertSame(['uid' => 8100, 'title' => 'Products'], $data['results'][0]['section']);

        self::assertSame(0, $this->search('fahrrad')['totalItems']);
        self::assertSame(0, $this->search('bicycle', [], 0, 'http://localhost/de')['totalItems']);
    }

    #[Test]
    public function pagesNoLongerDeliveredAreLeftOutBeforePaging(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('pages');
        $connection->update('pages', ['hidden' => 1], ['uid' => 8102]);
        $connection->update('pages', ['hidden' => 1], ['uid' => 8111]);
        // A folder now: its subpages stay.
        $connection->update('pages', ['doktype' => 254], ['uid' => 8100]);

        $data = $this->search('bicycle', ['itemsPerPage' => '3']);
        self::assertSame(2, $data['totalItems']);
        self::assertEqualsCanonicalizing([8101, 8110], array_column($data['results'], 'uid'));
        self::assertSame(0, $this->search('fahrrad', [], 0, 'http://localhost/de')['totalItems']);
    }

    #[Test]
    public function urlsAreOnTheFrontendBase(): void
    {
        $this->changeMainSettings(static fn (array $settings): array => array_replace_recursive($settings, ['tca_api_headless' => ['frontendBase' => 'https://www.example.com/']]));

        self::assertSame('https://www.example.com/products/bicycles', $this->resultFor($this->search('gravel'), 8101)['url']);
    }

    #[Test]
    public function theQueryIsBounded(): void
    {
        $invalid = [
            [],
            ['q' => ''],
            ['q' => '   '],
            ['q' => str_repeat('a', 201)],
            ['q' => ['bicycle']],
            ['q' => 'bicycle', 'page' => '0'],
            ['q' => 'bicycle', 'page' => '1.5'],
            ['q' => 'bicycle', 'itemsPerPage' => '0'],
            ['q' => 'bicycle', 'itemsPerPage' => '51'],
            ['q' => 'bicycle', 'section' => 'products'],
            ['q' => 'bicycle', 'section' => "8100\n"],
        ];
        foreach ($invalid as $parameters) {
            $response = $this->fetch('/_api/headless_search?' . http_build_query($parameters));
            self::assertSame(400, $response->getStatusCode(), json_encode($parameters) . ': ' . $response->getBody());
            self::assertSame(['error' => 'invalid_request'], $this->json($response));
        }

        self::assertSame(50, $this->search(str_repeat('a', 200), ['itemsPerPage' => '50'])['itemsPerPage']);
    }

    #[Test]
    public function resultsAreNeverCached(): void
    {
        self::assertSame('private, no-store', $this->fetch('/_api/headless_search?q=bicycle')->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function aSiteWithoutSearchHasNoSearchResource(): void
    {
        $this->changeMainSettings(static fn (array $settings): array => array_replace_recursive($settings, ['tca_api_headless' => ['search' => ['enabled' => false]]]));

        self::assertSame(404, $this->fetch('/_api/headless_search?q=bicycle')->getStatusCode());
        self::assertArrayNotHasKey('/_api/headless_search', $this->openApiDocument('main')['paths']);
        self::assertArrayNotHasKey('/_api/headless_search', $this->openApiDocument('other')['paths']);
    }

    #[Test]
    public function aSiteWithoutHeadlessDeliveryAnswersNotFound(): void
    {
        // The document declares the answer while the site delivers headless.
        $this->document();
        $this->changeMainSettings(static fn (array $settings): array => array_replace_recursive($settings, ['tca_api_headless' => ['enabled' => false]]));

        $response = $this->fetch('/_api/headless_search?q=bicycle');
        $this->assertDeclared($response);
        self::assertSame(['error' => 'not_found'], $this->json($response));
    }

    #[Test]
    public function theDocumentDescribesTheSearchInsteadOfPageRecords(): void
    {
        $document = $this->document();
        $operation = $document['paths']['/_api/headless_search']['get'];

        self::assertSame(['q', 'page', 'itemsPerPage', 'section'], array_slice(array_column($operation['parameters'], 'name'), 0, 4));
        self::assertSame(['200', '400', '404'], array_map('strval', array_keys($operation['responses'])));
        self::assertArrayNotHasKey('/_api/headless_search/{uid}', $document['paths']);
        self::assertArrayNotHasKey('HeadlessSearchRead', $document['components']['schemas']);
        self::assertArrayNotHasKey('HeadlessSearchCollection', $document['components']['schemas']);

        preg_match_all("/error\\(\\d+, '([a-z_]+)'\\)/", (string)file_get_contents(__DIR__ . '/../../../Classes/OperationHandler/HeadlessSearchHandler.php'), $matches);
        self::assertEqualsCanonicalizing(array_values(array_unique($matches[1])), $document['components']['schemas']['HeadlessSearchError']['properties']['error']['enum']);
    }

    /**
     * Renders a frontend page, which indexes it.
     */
    private function render(string $url, int $frontendUser = 0): void
    {
        $context = $frontendUser > 0 ? (new InternalRequestContext())->withFrontendUserId($frontendUser) : new InternalRequestContext();
        $response = $this->executeFrontendSubRequest(new InternalRequest($url), $context);
        self::assertSame(200, $response->getStatusCode(), $url);
    }

    /**
     * A search with status 200, valid against the OpenAPI document.
     *
     * @param array<string, string> $parameters
     * @return array<string, mixed>
     */
    private function search(string $query, array $parameters = [], int $frontendUser = 0, string $base = 'http://localhost'): array
    {
        $response = $this->fetch('/_api/headless_search?' . http_build_query(['q' => $query] + $parameters), $frontendUser, $base);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $this->assertDeclared($response);

        return $this->json($response);
    }

    private function fetch(string $path, int $frontendUser = 0, string $base = 'http://localhost'): ResponseInterface
    {
        $context = $frontendUser > 0 ? (new InternalRequestContext())->withFrontendUserId($frontendUser) : new InternalRequestContext();

        return $this->executeFrontendSubRequest(new InternalRequest($base . $path), $context);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function resultFor(array $data, int $uid): array
    {
        foreach ($data['results'] as $result) {
            if ($result['uid'] === $uid) {
                return $result;
            }
        }
        self::fail('No result for page ' . $uid);
    }

    private function assertDeclared(ResponseInterface $response): void
    {
        $document = $this->document();
        $status = (string)$response->getStatusCode();
        $declared = $document['paths']['/_api/headless_search']['get']['responses'][$status]['content']['application/json']['schema'] ?? null;
        self::assertIsArray($declared, 'Status ' . $status . ' is not declared: ' . $response->getBody());
        $root = json_decode((string)json_encode($declared + ['components' => $document['components']]));
        $body = json_decode((string)$response->getBody());

        $validator = new Validator();
        $validator->validate($body, $root, Constraint::CHECK_MODE_NORMAL);
        self::assertTrue($validator->isValid(), $status . ': ' . json_encode($validator->getErrors()));
    }

    /**
     * @return array<string, mixed>
     */
    private function document(): array
    {
        return $this->document ??= $this->openApiDocument('main');
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function changeMainSettings(callable $change): void
    {
        $path = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        file_put_contents($path, Yaml::dump($change(Yaml::parseFile($path)), 4));
        $this->get(CacheManager::class)->getCache('core')->flush();
    }
}
