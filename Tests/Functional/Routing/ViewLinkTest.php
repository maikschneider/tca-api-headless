<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Routing;

use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Backend\Routing\PreviewUriBuilder;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The backend's "View" of a page, built like the page and list modules do:
 * the site "main" with a frontend base, the site "other" without one.
 * Pages of Fixtures/Preview/preview.csv and Fixtures/pages.csv.
 */
final class ViewLinkTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'workspaces'];

    /** Start of the scheduled page 1702 of the fixture. */
    private const SCHEDULED_START = 1893456000;

    // Copied in setUp() instead, to give "main" a frontend base.
    protected array $pathsToLinkInTestInstance = [];

    protected function setUp(): void
    {
        parent::setUp();

        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $settingsFile = $this->instancePath . '/typo3conf/sites/main/settings.yaml';
        $settings = Yaml::parseFile($settingsFile);
        $settings['tca_api_headless']['frontendBase'] = 'https://www.example.org/app/';
        file_put_contents($settingsFile, Yaml::dump($settings, 4));

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/Preview/preview.csv');
        $this->setUpBackendUser(1700);
    }

    protected function tearDown(): void
    {
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(0));
        parent::tearDown();
    }

    #[Test]
    public function aPageOpensOnTheFrontendBase(): void
    {
        self::assertSame('https://www.example.org/app/hidden-page', (string)PreviewUriBuilder::create(1701)->buildUri());
    }

    #[Test]
    public function aScheduledPageKeepsItsSimulatedTime(): void
    {
        $this->moveClockTo(self::SCHEDULED_START - 3600);

        self::assertSame(
            'https://www.example.org/app/scheduled-section/below?ADMCMD_simTime=' . self::SCHEDULED_START,
            (string)PreviewUriBuilder::create(1703)->buildUri(),
        );
    }

    #[Test]
    public function aSiteWithoutFrontendBaseKeepsItsUrl(): void
    {
        self::assertSame('http://other.localhost/other-page', (string)PreviewUriBuilder::create(11)->buildUri());
    }

    #[Test]
    public function aHostLessSiteBaseMovesItsRootRelativeUrls(): void
    {
        $configFile = $this->instancePath . '/typo3conf/sites/main/config.yaml';
        file_put_contents($configFile, str_replace("base: 'http://localhost/'", "base: '/'", (string)file_get_contents($configFile)));

        self::assertSame('https://www.example.org/app/hidden-page', (string)PreviewUriBuilder::create(1701)->buildUri());
    }

    #[Test]
    public function aWorkspaceOpensItsPagesOnTheFrontendBase(): void
    {
        $this->switchToWorkspace(1);

        self::assertSame('https://www.example.org/app/new-in-workspace', (string)PreviewUriBuilder::create(1704)->buildUri());
    }

    #[Test]
    public function aSiteWithoutFrontendBaseKeepsTheWorkspacePreviewOfTheBackend(): void
    {
        $this->switchToWorkspace(1);

        self::assertStringContainsString('/typo3/', (string)PreviewUriBuilder::create(11)->buildUri());
    }

    /**
     * Like the backend of a user working in a workspace.
     */
    private function switchToWorkspace(int $workspace): void
    {
        $GLOBALS['BE_USER']->setWorkspace($workspace);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect($workspace));
    }
}
