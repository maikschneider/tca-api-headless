<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApiHeadless\Composition\PageContentReader;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;

/**
 * b13/container grids (fixture extension headless_grid: grid_columns with the
 * regions left and right, grid_section with a column 210 without identifier)
 * on the site "grid", fixture Container/grid.csv: page 5000 with a two-column
 * grid that nests a section, a shortcut to a section on storage page 5001 and
 * a section holding a shortcut back to it; German translations (strict),
 * French content of its own (free) and versions in workspace 2.
 */
final class ContainerTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'workspaces'];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        'b13/container',
        __DIR__ . '/../Fixtures/Extensions/headless_grid',
    ];

    private const PAGE = 'http://grid.localhost/_api/headless_pages/5000';

    private const ADMIN = 5000;

    private const WORKSPACE = 2;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Container/grid', 'fe_groups', 'fe_users'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function aContainerHoldsTheContentOfItsColumnsByRegionInTheirOrder(): void
    {
        self::assertSame([
            'Intro',
            ['Columns' => [
                'left' => ['Left first', ['Nested section' => [210 => ['Deep divider', 'Deep text']]], 'Left second'],
                'right' => ['Right'],
            ]],
            ['Shared grid' => [['Stored section' => [210 => ['Stored text']]]]],
            ['Looping' => [210 => [['Back to the loop' => []]]]],
        ], self::outline($this->page(self::PAGE)['regions']['main']));
    }

    #[Test]
    public function childrenCarryTheColumnsOfTheirTypeOrTheFallbackKeys(): void
    {
        $columns = $this->page(self::PAGE)['regions']['main'][1];
        $section = $columns['regions']['left'][1];

        self::assertSame(['uid', 'CType', 'header', 'layout', 'frame_class', 'space_before_class', 'space_after_class', 'categories', 'regions'], array_keys($columns));
        self::assertSame(5002, $columns['regions']['left'][0]['uid']);
        self::assertSame('text', $columns['regions']['left'][0]['CType']);
        self::assertSame(['uid' => 5005, 'CType' => 'div', 'header' => 'Deep divider'], $section['regions'][210][0]);
    }

    #[Test]
    public function aChildIsShownOnlyToTheGroupsItIsGrantedTo(): void
    {
        self::assertSame(['Right'], self::outline($this->page(self::PAGE)['regions']['main'][1]['regions']['right']));
        self::assertSame(['Right', 'Members only'], self::outline($this->page(self::PAGE, frontendUser: 1)['regions']['main'][1]['regions']['right']));
    }

    #[Test]
    public function translatedChildrenFollowTheirContainerInConnectedMode(): void
    {
        self::assertSame(
            ['Einleitung', ['Spalten' => ['left' => ['Links zuerst'], 'right' => ['Rechts']]]],
            self::outline($this->page('http://grid.localhost/de/_api/headless_pages/5000')['regions']['main']),
        );
    }

    #[Test]
    public function inFreeModeAContainerHoldsTheChildrenOfItsLanguage(): void
    {
        // Gauche belongs to the French container, Droite to the default-language container it translates.
        self::assertSame(
            ['Introduction', ['Colonnes' => ['left' => ['Gauche'], 'right' => ['Droite']]]],
            self::outline($this->page('http://grid.localhost/fr/_api/headless_pages/5000')['regions']['main']),
        );
    }

    #[Test]
    public function aPreviewInAWorkspaceComposesTheVersionsOfChildren(): void
    {
        $main = $this->page(self::PAGE, workspace: self::WORKSPACE)['regions']['main'];

        self::assertSame(['Left first changed', 'Nested section', 'Left second'], array_column($main[1]['regions']['left'], 'header'));
        // A preview shows hidden content too.
        self::assertSame(['Hidden child', 'New in workspace'], array_column($main[1]['regions']['right'], 'header'));
        self::assertSame(['changed', 'new'], [$main[1]['regions']['left'][0]['previewState']['versionState'], $main[1]['regions']['right'][1]['previewState']['versionState']]);
        self::assertSame(['Intro', 'Columns', 'Shared grid', 'Right moved out', 'Looping'], array_column($main, 'header'));
    }

    #[Test]
    public function containersNestedDeeperThanTheLimitHaveEmptyRegions(): void
    {
        $content = $this->getConnectionPool()->getConnectionForTable('tt_content');
        $parent = 0;
        for ($level = 1; $level <= PageContentReader::MAX_CONTAINER_DEPTH + 2; $level++) {
            $uid = 5300 + $level;
            $content->insert('tt_content', ['uid' => $uid, 'pid' => 5002, 'colPos' => $parent === 0 ? 0 : 210, 'CType' => 'grid_section', 'header' => 'Level ' . $level, 'tx_container_parent' => $parent]);
            $parent = $uid;
        }
        $this->getConnectionPool()->getConnectionForTable('pages')->insert('pages', ['uid' => 5002, 'pid' => 5000, 'title' => 'Deep', 'slug' => '/deep', 'doktype' => 1]);

        $section = $this->page('http://grid.localhost/_api/headless_pages/5002')['regions']['main'][0];
        for ($level = 1; $level <= PageContentReader::MAX_CONTAINER_DEPTH; $level++) {
            self::assertSame('Level ' . $level, $section['header']);
            self::assertCount(1, $section['regions'][210]);
            $section = $section['regions'][210][0];
        }

        self::assertSame('Level ' . (PageContentReader::MAX_CONTAINER_DEPTH + 1), $section['header']);
        self::assertSame([210 => []], $section['regions']);
    }

    #[Test]
    public function theOpenApiDocumentTypesTheRegionsOfEachContainerType(): void
    {
        $document = $this->openApiDocument('grid');
        $schemas = $document['components']['schemas'];
        $mapping = $schemas['HeadlessContentRead']['discriminator']['mapping'];
        $item = ['oneOf' => [['$ref' => '#/components/schemas/HeadlessContentRead'], ['$ref' => '#/components/schemas/HeadlessContentFallbackRead']]];

        $columns = $schemas[substr($mapping['grid_columns'], \strlen('#/components/schemas/'))];
        self::assertSame(['left', 'right'], $columns['properties']['regions']['required']);
        self::assertSame(['type' => 'array', 'items' => $item], $columns['properties']['regions']['properties']['left']);
        self::assertFalse($columns['properties']['regions']['additionalProperties']);
        self::assertContains('regions', $columns['required']);
        $section = $schemas[substr($mapping['grid_section'], \strlen('#/components/schemas/'))];
        self::assertSame(['210'], $section['properties']['regions']['required']);
        self::assertArrayNotHasKey('regions', $schemas[substr($mapping['text'], \strlen('#/components/schemas/'))]['properties']);

        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request(self::PAGE));
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://grid.localhost/de/_api/headless_pages/5000'));
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://grid.localhost/fr/_api/headless_pages/5000'));
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->fetch(self::PAGE, workspace: self::WORKSPACE));
    }

    /**
     * @return array<string, mixed>
     */
    private function page(string $url, ?int $frontendUser = null, ?int $workspace = null): array
    {
        $response = $this->fetch($url, $frontendUser, $workspace);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        return $this->json($response);
    }

    /**
     * A request of a visitor, a frontend user or, in a workspace, a preview of an admin.
     */
    private function fetch(string $url, ?int $frontendUser = null, ?int $workspace = null): ResponseInterface
    {
        $request = new InternalRequest($url);
        $context = new InternalRequestContext();
        if ($frontendUser !== null) {
            $context = $context->withFrontendUserId($frontendUser);
        }
        if ($workspace !== null) {
            $context = $context->withBackendUserId(self::ADMIN)->withWorkspaceId($workspace);
            $request = $request->withAddedHeader('X-TCA-API-Preview', '1');
        }

        return $this->executeFrontendSubRequest($request, $context);
    }

    /**
     * The headers of $contents; a container as [header => its regions], a shortcut as [header => its records].
     *
     * @param list<array<string, mixed>> $contents
     * @return list<mixed>
     */
    private static function outline(array $contents): array
    {
        return array_map(static fn (array $content): mixed => match (true) {
            isset($content['regions']) => [$content['header'] => array_map(self::outline(...), $content['regions'])],
            isset($content['records']) => [$content['header'] => self::outline($content['records'])],
            default => $content['header'],
        }, $contents);
    }
}
