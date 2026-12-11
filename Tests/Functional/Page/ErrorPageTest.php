<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Page;

use JsonSchema\Constraints\Constraint;
use JsonSchema\Validator;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;

/**
 * A page not found comes with the error page its site configures for a 404:
 * "main" has page 2000 for 404, "second" points its handler for every code
 * to the same page of "main".
 */
final class ErrorPageTest extends AbstractApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['pages_composition', 'pages_error', 'tt_content_error'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pagesNotFound(): array
    {
        return [
            'missing page' => ['/_api/headless_pages/999'],
            'page of another site' => ['/_api/headless_pages/11'],
            'sysfolder' => ['/_api/headless_pages/3'],
            'page for a frontend user group' => ['/_api/headless_pages/7'],
        ];
    }

    #[Test]
    #[DataProvider('pagesNotFound')]
    public function aPageNotFoundKeeps404AndCarriesTheErrorPage(string $path): void
    {
        $response = $this->request('http://localhost' . $path);

        self::assertSame(404, $response->getStatusCode());
        $error = $this->json($response);
        self::assertSame(['hydra:Error', 'Not Found', 'Resource not found'], [$error['@type'], $error['hydra:title'], $error['hydra:description']]);
        self::assertSame(2000, $error['errorPage']['uid']);
        self::assertSame('Page not found', $error['errorPage']['title']);
        self::assertSame(['Page not found'], array_column($error['errorPage']['regions']['main'], 'header'));
    }

    #[Test]
    public function theErrorPageIsComposedLikeItsShow(): void
    {
        $show = $this->json($this->request('http://localhost/_api/headless_pages/2000'));

        self::assertSame($show, $this->json($this->request('http://localhost/_api/headless_pages/999'))['errorPage']);
    }

    #[Test]
    public function anErrorPageWithoutContentKeepsItsRegionsAnObject(): void
    {
        $this->getConnectionPool()->getConnectionForTable('tt_content')->delete('tt_content', ['pid' => 2000]);

        $body = (string)$this->request('http://localhost/_api/headless_pages/999')->getBody();
        self::assertStringContainsString('"regions":{}', $body);
        self::assertStringContainsString('"regions":{}', (string)$this->request('http://localhost/_api/headless_pages?path=/missing')->getBody());
    }

    #[Test]
    public function theErrorPageIsInTheRequestLanguage(): void
    {
        $errorPage = $this->json($this->request('http://localhost/de/_api/headless_pages/999'))['errorPage'];

        self::assertSame(2000, $errorPage['uid']);
        self::assertSame('Seite nicht gefunden', $errorPage['title']);
        self::assertSame(['Seite nicht gefunden'], array_column($errorPage['regions']['main'], 'header'));
        self::assertSame('Page introuvable', $this->json($this->request('http://localhost/fr/_api/headless_pages/999'))['errorPage']['title']);
    }

    #[Test]
    public function theErrorPageFallsBackLikeThePageInLanguagesWithAFallback(): void
    {
        // Italian falls back to English.
        self::assertSame('Page not found', $this->json($this->request('http://localhost/it/_api/headless_pages/999'))['errorPage']['title']);
    }

    #[Test]
    public function anErrorPageNotServedInTheRequestLanguageIsLeftOut(): void
    {
        // French has no fallback.
        $this->getConnectionPool()->getConnectionForTable('pages')->delete('pages', ['uid' => 2002]);

        $this->assertNotFoundWithoutErrorPage('http://localhost/fr/_api/headless_pages/999');
        self::assertArrayNotHasKey('errorPage', $this->lookUp('http://localhost/fr/_api/headless_pages?path=/missing'));
    }

    /**
     * @return array<string, array{array<string, int|string>}>
     */
    public static function errorPagesNotDelivered(): array
    {
        return [
            'hidden' => [['hidden' => 1]],
            'for a frontend user group' => [['fe_group' => '-2']],
            'deleted' => [['deleted' => 1]],
            'scheduled' => [['starttime' => 2000000000]],
            'sysfolder' => [['doktype' => 254]],
        ];
    }

    /**
     * @param array<string, int|string> $change
     */
    #[Test]
    #[DataProvider('errorPagesNotDelivered')]
    public function anErrorPageTheVisitorMayNotSeeIsLeftOut(array $change): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', $change, ['uid' => 2000]);

        $this->assertNotFoundWithoutErrorPage('http://localhost/_api/headless_pages/999');
        self::assertArrayNotHasKey('errorPage', $this->lookUp('http://localhost/_api/headless_pages?path=/missing'));
    }

    #[Test]
    public function anErrorPageThatIsNotFoundItselfHasNoErrorPage(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->update('pages', ['hidden' => 1], ['uid' => 2000]);

        $this->assertNotFoundWithoutErrorPage('http://localhost/_api/headless_pages/2000');
        $this->assertNotFoundWithoutErrorPage('http://localhost/fr/_api/headless_pages/2000');
    }

    #[Test]
    public function anErrorPageOfAnotherSiteIsLeftOut(): void
    {
        $this->assertNotFoundWithoutErrorPage('http://second.localhost/_api/headless_pages/999');
        self::assertArrayNotHasKey('errorPage', $this->lookUp('http://second.localhost/_api/headless_pages?path=/missing'));
    }

    #[Test]
    public function aMissingErrorPageIsLeftOut(): void
    {
        $this->getConnectionPool()->getConnectionForTable('pages')->delete('pages', ['uid' => 2000]);

        $this->assertNotFoundWithoutErrorPage('http://localhost/_api/headless_pages/999');
    }

    #[Test]
    public function theNavigationHasNoErrorPage(): void
    {
        $this->assertNotFoundWithoutErrorPage('http://localhost/_api/headless_navigation/999');
    }

    #[Test]
    public function anUnknownPathStaysAnEmptyCollectionWithTheErrorPage(): void
    {
        $collection = $this->lookUp('http://localhost/_api/headless_pages?path=/missing');

        self::assertSame([0, []], [$collection['hydra:totalItems'], $collection['hydra:member']]);
        self::assertSame($this->json($this->request('http://localhost/_api/headless_pages/2000')), $collection['errorPage']);
        self::assertSame('Seite nicht gefunden', $this->lookUp('http://localhost/de/_api/headless_pages?path=/missing')['errorPage']['title']);
    }

    #[Test]
    public function aPathOfAPageTheSiteDoesNotServeCarriesTheErrorPage(): void
    {
        self::assertSame(2000, $this->lookUp('http://localhost/_api/headless_pages?path=/other-page')['errorPage']['uid']);
    }

    #[Test]
    public function aFoundPathHasNoErrorPage(): void
    {
        self::assertArrayNotHasKey('errorPage', $this->lookUp('http://localhost/_api/headless_pages?path=/about'));
    }

    #[Test]
    public function errorPagesAreDocumented(): void
    {
        $document = $this->openApiDocument('main');
        $notFound = $document['paths']['/_api/headless_pages/{uid}']['get']['responses']['404']['content']['application/ld+json']['schema'];
        self::assertSame(['$ref' => '#/components/schemas/HeadlessPagesNotFound'], $notFound);
        self::assertSame('#/components/schemas/HeadlessPagesRead', $document['components']['schemas']['HeadlessPagesCollection']['properties']['errorPage']['$ref']);

        self::assertMatchesBody($document, 'HeadlessPagesNotFound', $this->request('http://localhost/_api/headless_pages/999'));
        self::assertMatchesBody($document, 'HeadlessPagesNotFound', $this->request('http://localhost/fr/_api/headless_pages/999'));
        self::assertMatchesBody($document, 'HeadlessPagesCollection', $this->request('http://localhost/_api/headless_pages?path=/missing'));
    }

    #[Test]
    public function anErrorPageThatDoesNotMatchTheSchemaFailsValidation(): void
    {
        $document = $this->openApiDocument('main');
        $body = $this->json($this->request('http://localhost/_api/headless_pages/999'));
        $body['errorPage'] = ['title' => 'No page'];

        self::assertFalse(self::validate($document, 'HeadlessPagesNotFound', $body));
    }

    private function assertNotFoundWithoutErrorPage(string $url): void
    {
        $response = $this->request($url);

        self::assertSame(404, $response->getStatusCode(), $url);
        self::assertArrayNotHasKey('errorPage', $this->json($response), $url);
    }

    /**
     * @return array<string, mixed>
     */
    private function lookUp(string $url): array
    {
        $response = $this->request($url);
        self::assertSame(200, $response->getStatusCode(), $url . ': ' . $response->getBody());

        return $this->json($response);
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function assertMatchesBody(array $document, string $schema, ResponseInterface $response): void
    {
        self::assertTrue(self::validate($document, $schema, json_decode((string)$response->getBody(), false, 512, JSON_THROW_ON_ERROR)), $schema . ': ' . $response->getBody());
    }

    /**
     * @param array<string, mixed> $document
     */
    private static function validate(array $document, string $schema, mixed $body): bool
    {
        $root = json_decode((string)json_encode(['$ref' => '#/components/schemas/' . $schema, 'components' => $document['components']]));
        $validator = new Validator();
        $data = json_decode((string)json_encode($body));
        $validator->validate($data, $root, Constraint::CHECK_MODE_NORMAL);

        return $validator->isValid();
    }
}
