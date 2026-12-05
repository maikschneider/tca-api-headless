<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * Forms stay uncached on a site that turns the response cache on.
 */
final class FormCacheTest extends AbstractFormTestCase
{
    protected array $pathsToLinkInTestInstance = [];

    private const SITES = [
        'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Cache/main-settings.yaml' => 'typo3conf/sites/main/settings.yaml',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        // Copied for every test: FunctionalTestCase::tearDown() removes site configurations that aren't linked.
        (new Testbase())->providePathsInTestInstance($this->instancePath, self::SITES);
        $this->get(CacheManager::class)->getCache('tca_api')->flush();
    }

    #[Test]
    public function formsAreNeitherStoredNorReplayedWhileThePageIsCached(): void
    {
        foreach (['MISS', 'HIT'] as $cache) {
            $page = $this->request('http://localhost/_api/headless_pages/1600');
            self::assertSame($cache, $page->getHeaderLine('X-TCA-API-Cache'));
            self::assertSame([['uid' => 1600, 'CType' => 'form_formframework', 'header' => 'Contact form']], $this->json($page)['regions']['main']);
        }

        $first = $this->request('http://localhost/_api/headless_forms/1600');
        $second = $this->request('http://localhost/_api/headless_forms/1600');
        $begin = $this->uncached($first, 200) + ['uid' => 1600];
        self::assertNotSame($begin['state'], $this->uncached($second, 200)['state']);

        $submissions = [
            $this->submit($begin, self::CONTACT_VALUES, 'valid-attempt'),
            $this->submit($begin, self::CONTACT_VALUES, 'valid-attempt'),
        ];
        self::assertSame('completed', $this->uncached($submissions[0], 200)['status']);
        self::assertSame('completed', $this->uncached($submissions[1], 200)['status']);

        foreach ([$first, $second, ...$submissions] as $response) {
            self::assertFalse($response->hasHeader('X-TCA-API-Cache'));
        }
        self::assertSame(1, $this->rows(self::SUBMISSIONS));
        self::assertSame(1, $this->rows('cache_tca_api'), 'only the page is stored');
    }
}
