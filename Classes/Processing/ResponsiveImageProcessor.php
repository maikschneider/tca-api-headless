<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Processing;

use GuzzleHttp\Psr7\UriResolver;
use MaikSchneider\TcaApi\Configuration\ColumnDefinition;
use MaikSchneider\TcaApi\Serializer\FileProcessing\FileProcessor;
use MaikSchneider\TcaApi\Serializer\FileProcessing\FileProcessorInterface;
use MaikSchneider\TcaApiHeadless\Cache\CacheDependencies;
use MaikSchneider\TcaApiHeadless\Media\MediaDescriptors;
use MaikSchneider\TcaApiHeadless\Routing\FrontendBase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Imaging\ImageManipulation\CropVariantCollection;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileType;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Extbase\Service\ImageService;

/**
 * Sends a file like FileProcessor, with absolute URLs, the image metadata and,
 * for an image, one entry per crop variant in "variants": a fallback in the
 * original format, at most as wide as the site's image profile allows, and per
 * format of the profile a srcset of the profile widths up to the fallback's
 * width. A format the graphics backend can't write is left out.
 *
 * The column's "image.cropVariant" names the one variant to send; without it,
 * every stored variant is sent, or "default" (uncropped) when none is stored.
 * URLs are absolute on the TYPO3 host, or on tca_api_headless.files.baseUrl.
 * "media" says how to play a video, audio or online media file (MediaDescriptors).
 * A cached response depends on the file and its metadata.
 */
final readonly class ResponsiveImageProcessor implements FileProcessorInterface
{
    public const DEFAULT_VARIANT = 'default';
    public const FORMATS = ['webp', 'avif'];
    private const DEFAULT_WIDTHS = [640, 1024, 1440, 1920];
    private const DEFAULT_MAX_WIDTH = 2560;

    public function __construct(
        private FileProcessor $fileProcessor,
        private ImageService $imageService,
        private LoggerInterface $logger,
        private CacheDependencies $cacheDependencies,
        private MediaDescriptors $mediaDescriptors,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function process(FileReference $fileReference, ColumnDefinition $columnConfig): array
    {
        $request = $GLOBALS['TYPO3_REQUEST'] ?? null;
        $site = $request instanceof ServerRequestInterface ? $request->getAttribute('site') : null;
        $site = $site instanceof Site ? $site : null;
        $baseUrl = $this->baseUrl($site);
        $original = $fileReference->getOriginalFile();
        $this->cacheDependencies->dependOnFile($original);

        $file = $this->fileProcessor->process($fileReference, $columnConfig);
        $file['publicUrl'] = $this->url($fileReference, $request, $baseUrl);
        $file['metadata'] = [
            'title' => $file['metadata']['title'],
            'alternative' => $fileReference->getAlternative() ?: null,
            'description' => $file['metadata']['description'],
            'copyright' => $original->getProperty('copyright') ?: null,
        ];
        $file['variants'] = new \stdClass();
        $file['media'] = $this->mediaDescriptors->describe(
            $fileReference,
            $file['publicUrl'],
            fn (File|FileReference $poster): ?string => $this->posterUrl($poster, $site, $request, $baseUrl),
        );
        if (!$original->isType(FileType::IMAGE) || $file['publicUrl'] === null) {
            return $file;
        }

        // Vector images scale themselves: no raster sources.
        $formats = $original->getExtension() === 'svg' ? [] : $this->formats($site);
        $widths = $this->widths($site);
        $maxWidth = $this->maxWidth($site);
        $cropJson = (string)($fileReference->getProperty('crop') ?? '');
        $crops = CropVariantCollection::create($cropJson);

        $variants = [];
        foreach ($this->variantIds($cropJson, $columnConfig) as $id) {
            $area = $crops->getCropArea($id);
            $crop = $area->isEmpty() ? null : $area->makeAbsoluteBasedOnFile($original);

            $fallback = $this->imageService->applyProcessingInstructions($fileReference, ['maxWidth' => $maxWidth, 'crop' => $crop]);
            $width = (int)$fallback->getProperty('width');
            if ($original->getExtension() !== 'svg' && $width > $maxWidth) {
                $this->logger->error('Image {file} could not be scaled to the configured maximum width {width}', ['file' => $original->getUid(), 'width' => $maxWidth]);
                continue;
            }
            $cropsOriginal = $crop !== null && ($crop->getWidth() < (float)$original->getProperty('width') || $crop->getHeight() < (float)$original->getProperty('height'));
            if ($original->getExtension() !== 'svg' && $cropsOriginal && $fallback->usesOriginalFile()) {
                $this->logger->error('Image {file} could not be cropped to variant {variant}', ['file' => $original->getUid(), 'variant' => $id]);
                continue;
            }
            $sources = [];
            foreach ($width > 0 ? $formats : [] as $format) {
                $srcset = [];
                foreach ([...array_filter($widths, static fn (int $candidate): bool => $candidate < $width), $width] as $candidate) {
                    $processed = $this->imageService->applyProcessingInstructions($fileReference, ['width' => (string)$candidate, 'crop' => $crop, 'fileExtension' => $format]);
                    // Core writes another format when the graphics backend can't write this one.
                    if (strtolower($processed->getExtension()) !== $format || (int)$processed->getProperty('width') !== $candidate) {
                        continue 2;
                    }
                    $srcset[] = ['url' => $this->url($processed, $request, $baseUrl), 'width' => (int)$processed->getProperty('width')];
                }
                $sources[] = ['format' => $format, 'srcset' => $srcset];
            }

            $variants[$id] = [
                'fallback' => ['url' => $this->url($fallback, $request, $baseUrl), 'width' => $width, 'height' => (int)$fallback->getProperty('height')],
                'sources' => $sources,
            ];
        }
        $file['variants'] = (object)$variants;

        return $file;
    }

    /**
     * @return list<string>
     */
    private function variantIds(string $cropJson, ColumnDefinition $columnConfig): array
    {
        $variant = $columnConfig->image?->cropVariant;
        if ($variant !== null) {
            return [$variant];
        }
        $stored = $cropJson !== '' ? json_decode($cropJson, true) : null;
        $ids = \is_array($stored) ? array_values(array_filter(array_keys($stored), \is_string(...))) : [];

        return $ids !== [] ? $ids : [self::DEFAULT_VARIANT];
    }

    /**
     * The URL of a video's poster image, at most as wide as the image profile
     * allows; null when it can't be scaled down that far.
     */
    private function posterUrl(File|FileReference $poster, ?Site $site, mixed $request, ?string $baseUrl): ?string
    {
        $this->cacheDependencies->dependOnFile($poster instanceof FileReference ? $poster->getOriginalFile() : $poster);
        $maxWidth = $this->maxWidth($site);
        $processed = $this->imageService->applyProcessingInstructions($poster, ['maxWidth' => $maxWidth]);
        if ($poster->getExtension() !== 'svg' && (int)$processed->getProperty('width') > $maxWidth) {
            $this->logger->error('Poster {file} could not be scaled to the configured maximum width {width}', ['file' => $poster->getUid(), 'width' => $maxWidth]);
            return null;
        }

        return $this->url($processed, $request, $baseUrl);
    }

    /**
     * The absolute URL of a file, on the base URL when one is set.
     */
    private function url(FileInterface $file, mixed $request, ?string $baseUrl): ?string
    {
        $url = $this->imageService->getImageUri($file);
        if ($url === '') {
            return null;
        }
        $normalizedParams = $request instanceof ServerRequestInterface ? $request->getAttribute('normalizedParams') : null;
        $siteUrl = $normalizedParams instanceof NormalizedParams ? $normalizedParams->getSiteUrl() : '';
        if ($siteUrl === '') {
            return $this->imageService->getImageUri($file, true);
        }
        $url = (string)UriResolver::resolve(new Uri($siteUrl), new Uri($url));
        if (!str_starts_with($url, $siteUrl)) {
            return $url;
        }
        if ($baseUrl === null) {
            $site = $request->getAttribute('site');
            $base = $site instanceof Site ? $site->getBase() : null;
            if ($base === null || $base->getHost() === '') {
                return $url;
            }
            $baseUrl = (string)(new Uri($siteUrl))
                ->withHost($base->getHost())
                ->withScheme($base->getScheme() ?: (new Uri($siteUrl))->getScheme())
                ->withPort($base->getPort());
        }

        return rtrim($baseUrl, '/') . '/' . substr($url, \strlen($siteUrl));
    }

    /**
     * @return list<int>
     */
    private function widths(?Site $site): array
    {
        $widths = [];
        foreach ((array)($site?->getSettings()->get('tca_api_headless.images.widths', self::DEFAULT_WIDTHS) ?? self::DEFAULT_WIDTHS) as $value) {
            $width = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($width === false) {
                $this->logger->warning('Ignoring the invalid image width "{value}" of site "{site}"', ['value' => $value, 'site' => $site?->getIdentifier()]);
                continue;
            }
            $widths[] = $width;
        }
        $widths = array_values(array_unique($widths));
        sort($widths);

        return $widths;
    }

    /**
     * @return list<string>
     */
    private function formats(?Site $site): array
    {
        $formats = [];
        foreach ((array)($site?->getSettings()->get('tca_api_headless.images.formats', ['webp']) ?? ['webp']) as $value) {
            $format = strtolower(trim((string)$value));
            if (!\in_array($format, self::FORMATS, true)) {
                $this->logger->warning('Ignoring the unsupported image format "{value}" of site "{site}"', ['value' => $value, 'site' => $site?->getIdentifier()]);
                continue;
            }
            $formats[] = $format;
        }

        return array_values(array_unique($formats));
    }

    private function maxWidth(?Site $site): int
    {
        $value = $site?->getSettings()->get('tca_api_headless.images.maxWidth', self::DEFAULT_MAX_WIDTH);
        $maxWidth = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($maxWidth === false) {
            $this->logger->warning('Ignoring the invalid image max width "{value}" of site "{site}"', ['value' => $value, 'site' => $site?->getIdentifier()]);
            return self::DEFAULT_MAX_WIDTH;
        }

        return $maxWidth;
    }

    private function baseUrl(?Site $site): ?string
    {
        $value = trim((string)($site?->getSettings()->get('tca_api_headless.files.baseUrl', '') ?? ''));
        if ($value === '') {
            return null;
        }
        if (!FrontendBase::isBaseUrl($value)) {
            $this->logger->warning('Invalid files base URL of site "{site}", using the TYPO3 host: {value}', ['site' => $site?->getIdentifier(), 'value' => $value]);
            return null;
        }

        return $value;
    }
}
