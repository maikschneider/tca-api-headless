<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Content;

use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApiHeadless\Processing\ResponsiveImageProcessor;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Content images with the image profile of the site. The test instance processes
 * images with GraphicsMagick (see AvifImageProfileTest for ImageMagick).
 */
final class ImageProfilesTest extends AbstractImageTestCase
{
    #[Test]
    public function anImageSendsEveryStoredCropVariantWithAFallbackAndAWebpSrcset(): void
    {
        [$landscape, $small] = $this->content(8501)['assets'];

        self::assertSame(['default', 'square'], array_keys($landscape['variants']));
        $this->assertVariant($landscape['variants']['default'], 'jpg', [2560, 1707], ['webp' => [640, 1024, 1440, 1920, 2560]]);
        $this->assertVariant($landscape['variants']['square'], 'jpg', [1500, 1500], ['webp' => [640, 1024, 1440, 1500]]);

        // Smaller than every profile width: its own width only, the fallback is the original.
        self::assertSame(['default'], array_keys($small['variants']));
        self::assertSame('http://localhost/fileadmin/og-image.png', $small['variants']['default']['fallback']['url']);
        $this->assertVariant($small['variants']['default'], 'png', [40, 21], ['webp' => [40]]);
    }

    #[Test]
    public function anImageWithoutStoredCropVariantsSendsTheUncroppedDefaultVariant(): void
    {
        $image = $this->content(8502)['image'][0];

        self::assertSame(['default'], array_keys($image['variants']));
        $this->assertVariant($image['variants']['default'], 'jpg', [2560, 1707], ['webp' => [640, 1024, 1440, 1920, 2560]]);
    }

    #[Test]
    public function theFileAndItsMetadataAreSentWithAbsoluteUrls(): void
    {
        $landscape = $this->content(8501)['assets'][0];

        self::assertSame([
            'uid' => 8503,
            'name' => 'landscape.jpg',
            'extension' => 'jpg',
            'publicUrl' => 'http://localhost/fileadmin/landscape.jpg',
            'mimeType' => 'image/jpeg',
            'fileSize' => 38666,
            'metadata' => ['title' => 'Evening', 'alternative' => 'Landscape', 'description' => 'A gradient', 'copyright' => null],
            'media' => null,
        ], array_diff_key($landscape, ['variants' => true]));

        $translated = $this->content(8501, '/de')['assets'][0];
        self::assertSame(['title' => 'Abend', 'alternative' => 'Landschaft', 'description' => 'Ein Verlauf', 'copyright' => null], $translated['metadata']);
        self::assertSame(['default', 'square'], array_keys($translated['variants']));
    }

    #[Test]
    public function filesThatAreNoImagesHaveNoVariantsAndVectorImagesNoRasterSources(): void
    {
        [$pdf, $svg] = $this->content(8503)['assets'];

        self::assertSame('http://localhost/fileadmin/brochure.pdf', $pdf['publicUrl']);
        self::assertSame([], $pdf['variants']);
        self::assertSame('Vector', $svg['metadata']['alternative']);
        self::assertSame(['default' => ['fallback' => ['url' => 'http://localhost/fileadmin/vector.svg', 'width' => 100, 'height' => 50], 'sources' => []]], $svg['variants']);
    }

    #[Test]
    public function aFormatTheGraphicsBackendCannotWriteIsLeftOut(): void
    {
        // GraphicsMagick reads AVIF but can't write it; gif and "wide" are no valid values.
        $this->writeSettings(['images' => ['widths' => ['800', '400', 'wide', '800'], 'formats' => ['avif', 'webp', 'gif'], 'maxWidth' => 1200]]);

        $image = $this->content(8502)['image'][0];

        $this->assertVariant($image['variants']['default'], 'jpg', [1200, 800], ['webp' => [400, 800, 1200]]);
    }

    #[Test]
    public function imageUrlsUseTheFilesBaseUrlButNeverTheFrontendBase(): void
    {
        $this->writeSettings(['frontendBase' => 'https://www.example.org/', 'files' => ['baseUrl' => 'https://cdn.example.org/assets/']]);

        $landscape = $this->content(8501)['assets'][0];

        self::assertSame('https://cdn.example.org/assets/fileadmin/landscape.jpg', $landscape['publicUrl']);
        $urls = [$landscape['variants']['default']['fallback']['url'], ...array_column($landscape['variants']['default']['sources'][0]['srcset'], 'url')];
        self::assertCount(6, $urls);
        foreach ($urls as $url) {
            self::assertMatchesRegularExpression('#^https://cdn\.example\.org/assets/fileadmin/_processed_/\S+\.(jpg|webp)$#', $url);
        }
    }

    #[Test]
    public function anInvalidFilesBaseUrlKeepsTheTypo3Host(): void
    {
        $this->writeSettings(['files' => ['baseUrl' => 'cdn.example.org']]);

        self::assertSame('http://localhost/fileadmin/landscape.jpg', $this->content(8501)['assets'][0]['publicUrl']);
    }

    #[Test]
    public function aColumnCanNameTheOneCropVariantToSend(): void
    {
        $reference = $this->get(ResourceFactory::class)->getFileReferenceObject(8510);
        $site = $this->get(SiteFinder::class)->getSiteByIdentifier('main');
        $request = (new ServerRequest('http://localhost/', 'GET', null, [], ['HTTP_HOST' => 'localhost', 'SCRIPT_NAME' => '/index.php']))
            ->withAttribute('site', $site)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $previous = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute('normalizedParams', new NormalizedParams($request->getServerParams(), [], \TYPO3\CMS\Core\Core\Environment::getPublicPath() . '/index.php', \TYPO3\CMS\Core\Core\Environment::getPublicPath()));
        try {
            $processor = GeneralUtility::makeInstance(ResponsiveImageProcessor::class);
            $square = $processor->process($reference, ColumnDefinition::fromArray(['image' => ['cropVariant' => 'square']]));
            $unknown = $processor->process($reference, ColumnDefinition::fromArray(['image' => ['cropVariant' => 'portrait']]));
            $numeric = $processor->process($reference, ColumnDefinition::fromArray(['image' => ['cropVariant' => '0']]));
        } finally {
            $GLOBALS['TYPO3_REQUEST'] = $previous;
        }

        $square['variants'] = (array)$square['variants'];
        $unknown['variants'] = (array)$unknown['variants'];
        self::assertSame(['square'], array_keys($square['variants']));
        self::assertInstanceOf(\stdClass::class, json_decode(json_encode($numeric, JSON_THROW_ON_ERROR), false, 512, JSON_THROW_ON_ERROR)->variants);
        $this->assertVariant($square['variants']['square'], 'jpg', [1500, 1500], ['webp' => [640, 1024, 1440, 1500]]);
        // A variant the reference doesn't store is the uncropped image.
        self::assertSame(['portrait'], array_keys($unknown['variants']));
        $this->assertVariant($unknown['variants']['portrait'], 'jpg', [2560, 1707], ['webp' => [640, 1024, 1440, 1920, 2560]]);
    }

    #[Test]
    public function theSiteBaseDefinesTheFileHostEvenOnAnotherRequestHost(): void
    {
        $reference = $this->get(ResourceFactory::class)->getFileReferenceObject(8510);
        $site = new \TYPO3\CMS\Core\Site\Entity\Site('files', 1, [
            'base' => 'https://cms.example.org/site/',
            'languages' => [['languageId' => 0, 'locale' => 'en_US.UTF-8', 'base' => '/']],
        ]);
        $request = (new ServerRequest('http://api.example.org/', 'GET', null, [], ['HTTP_HOST' => 'api.example.org', 'SCRIPT_NAME' => '/index.php']))
            ->withAttribute('site', $site)
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_FE);
        $previous = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $GLOBALS['TYPO3_REQUEST'] = $request->withAttribute('normalizedParams', new NormalizedParams($request->getServerParams(), [], \TYPO3\CMS\Core\Core\Environment::getPublicPath() . '/index.php', \TYPO3\CMS\Core\Core\Environment::getPublicPath()));
        try {
            $image = GeneralUtility::makeInstance(ResponsiveImageProcessor::class)->process($reference, ColumnDefinition::fromArray([]));
        } finally {
            $GLOBALS['TYPO3_REQUEST'] = $previous;
        }

        self::assertSame('https://cms.example.org/fileadmin/landscape.jpg', $image['publicUrl']);
        self::assertStringStartsWith('https://cms.example.org/fileadmin/', $image['variants']->default['fallback']['url']);
    }

    #[Test]
    public function imagesAreTypedInTheOpenApiDocument(): void
    {
        $document = $this->openApiDocument('main');

        $schemas = $document['components']['schemas'];
        $images = ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/HeadlessImage']];
        self::assertSame(['type' => 'integer'], $schemas['HeadlessContentImageRead']['properties']['imagewidth']);
        self::assertSame(['type' => 'integer'], $schemas['HeadlessContentImageRead']['properties']['imageheight']);
        self::assertSame($images, $schemas['HeadlessContentTextmediaRead']['properties']['assets']);
        self::assertSame($images, $schemas['HeadlessContentImageRead']['properties']['image']);
        self::assertSame($images, $schemas['HeadlessContentTextpicRead']['properties']['image']);
        self::assertSame(['uid', 'name', 'extension', 'publicUrl', 'mimeType', 'fileSize', 'metadata', 'variants', 'media'], $schemas['HeadlessImage']['required']);
        self::assertSame(['fallback', 'sources'], $schemas['HeadlessImageVariant']['required']);
        // The files of file links stay files.
        self::assertSame(['type' => 'array', 'items' => ['$ref' => '#/components/schemas/FileObject']], $schemas['HeadlessContentUploadsRead']['properties']['media']);

        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://localhost/_api/headless_pages/8500'));
        self::assertMatchesSchema($document, 'HeadlessPagesRead', $this->request('http://localhost/de/_api/headless_pages/8500'));
    }
}
