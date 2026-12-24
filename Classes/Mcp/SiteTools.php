<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Mcp;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * The read-only tools of the MCP endpoint: reads of the request's site
 * language through HeadlessApi. Page and navigation reads preview when the
 * request carries Bearer credentials; search and the page list stay
 * anonymous.
 *
 * @internal
 */
final readonly class SiteTools
{
    public const FORMAT_MARKDOWN = 'markdown';
    public const FORMAT_JSON = 'json';

    private const READ_ONLY = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];

    public function __construct(
        private HeadlessApi $api,
    ) {
    }

    /**
     * The tools as tools/list describes them, in a fixed order.
     *
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        $positiveInteger = ['type' => 'integer', 'minimum' => 1];

        return [
            self::tool(
                'get_page',
                'Get page',
                'One page of the site: as Markdown (title, summary, content of its regions) or, with format "json", as the JSON of the headless API with SEO metadata, breadcrumbs and language versions. Pass either "path" (e.g. from list_pages) or "uid" (e.g. from search or get_navigation).',
                [
                    'path' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 2000, 'description' => 'Page path below the base of the site language, e.g. "/about".'],
                    'uid' => $positiveInteger + ['description' => 'Page uid.'],
                    'format' => ['type' => 'string', 'enum' => [self::FORMAT_MARKDOWN, self::FORMAT_JSON], 'default' => self::FORMAT_MARKDOWN, 'description' => 'Markdown (default, compact) or the JSON of the headless API.'],
                ],
            ),
            self::tool(
                'search',
                'Search',
                'Full-text search over the pages of the site; returns uid, title, url and an excerpt per result.',
                [
                    'q' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 200, 'description' => 'Search words.'],
                    'page' => $positiveInteger + ['description' => 'Page of the results, starting at 1.'],
                    'itemsPerPage' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Results per page, 10 by default.'],
                ],
                ['q'],
            ),
            self::tool(
                'get_navigation',
                'Get navigation',
                'The menu tree below a page (the site root by default), with uid, title and url of every entry.',
                [
                    'uid' => $positiveInteger + ['description' => 'uid of the page the tree starts at; the site root when omitted.'],
                    'depth' => $positiveInteger + ['description' => 'Number of page levels below the page.'],
                ],
            ),
            self::tool(
                'list_pages',
                'List pages',
                'The pages of the site from its sitemap, each with "path" for get_page and its public "url". Paginated: read "totalPages".',
                [
                    'page' => $positiveInteger + ['description' => 'Page of the sitemap, starting at 1.'],
                ],
            ),
        ];
    }

    /**
     * @return array<string, mixed> the result of the tool, an error result for a call it can't answer
     * @throws ProtocolError for an unknown tool
     */
    public function call(string $name, mixed $arguments, ServerRequestInterface $request): array
    {
        $definition = array_values(array_filter($this->definitions(), static fn (array $tool): bool => $tool['name'] === $name))[0] ?? null;
        if ($definition === null) {
            throw new ProtocolError(ProtocolError::INVALID_PARAMS, \sprintf('Unknown tool "%s".', $name));
        }

        try {
            $arguments = ToolArguments::validate($definition['inputSchema'], $arguments);
            $text = match ($name) {
                'get_page' => $this->getPage($request, $arguments['path'] ?? null, $arguments['uid'] ?? null, $arguments['format'] ?? self::FORMAT_MARKDOWN),
                'search' => self::encode($this->readJson($request, 'headless_search', ['q' => $arguments['q'], 'page' => $arguments['page'] ?? null, 'itemsPerPage' => $arguments['itemsPerPage'] ?? null])),
                'get_navigation' => self::encode($this->readJson($request, 'headless_navigation/' . ($arguments['uid'] ?? self::site($request)->getRootPageId()), ['depth' => $arguments['depth'] ?? null], true)),
                default => self::encode($this->listPages($request, (int)($arguments['page'] ?? 1))),
            };
        } catch (ToolCallFailed|\JsonException $failure) {
            return ['content' => [self::text($failure->getMessage())], 'isError' => true];
        }

        return ['content' => [self::text($text)]];
    }

    public function instructions(ServerRequestInterface $request): string
    {
        $language = self::language($request);

        return \sprintf(
            'Read-only access to the published pages of the website %s in %s. Find pages with list_pages, search or get_navigation, then read them with get_page.',
            (string)$language->getBase(),
            $language->getTitle(),
        );
    }

    private function getPage(ServerRequestInterface $request, int|string|null $path, int|string|null $uid, int|string $format): string
    {
        if (($path === null) === ($uid === null)) {
            throw new ToolCallFailed('Pass either "path" or "uid".');
        }
        if ($format === self::FORMAT_JSON) {
            return self::encode($this->pageJson($request, $path, $uid));
        }

        $response = $uid !== null
            ? $this->api->read($request, 'headless_markdown/' . $uid, [], true)
            : $this->api->read($request, 'headless_markdown', ['path' => $path], true);
        if ($response->getStatusCode() === 404 && $path !== null) {
            $redirect = $this->redirectOf($request, (string)$path);
            if ($redirect !== null) {
                return 'Redirect: ' . $redirect;
            }
            throw new ToolCallFailed(\sprintf('No page at "%s".', $path));
        }

        return (string)self::expectOk($response)->getBody();
    }

    /**
     * @return array<string, mixed>
     */
    private function pageJson(ServerRequestInterface $request, int|string|null $path, int|string|null $uid): array
    {
        if ($uid === null) {
            $lookup = $this->readJson($request, 'headless_pages', ['path' => $path], true);
            if (isset($lookup['redirect'])) {
                return ['redirect' => $lookup['redirect']];
            }
            $uid = (int)($lookup['hydra:member'][0]['uid'] ?? 0);
            if ($uid === 0) {
                throw new ToolCallFailed(\sprintf('No page at "%s".', $path));
            }
        }

        return $this->readJson($request, 'headless_pages/' . $uid, [], true);
    }

    private function redirectOf(ServerRequestInterface $request, string $path): ?string
    {
        $lookup = $this->api->read($request, 'headless_pages', ['path' => $path]);
        if ($lookup->getStatusCode() !== 200) {
            return null;
        }
        $redirect = self::decode($lookup)['redirect'] ?? null;

        return \is_array($redirect) && \is_string($redirect['url'] ?? null) ? $redirect['url'] : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function listPages(ServerRequestInterface $request, int $page): array
    {
        $sitemap = $this->readJson($request, 'headless_sitemap', ['sitemap' => 'pages', 'page' => $page]);
        $base = self::pageUrlBasePath($request);
        $pages = [];
        foreach ((array)($sitemap['urls'] ?? []) as $url) {
            $location = (string)($url['loc'] ?? '');
            $urlPath = (string)parse_url($location, PHP_URL_PATH);
            $pages[] = [
                'path' => str_starts_with($urlPath . '/', $base) ? '/' . substr($urlPath, \strlen($base)) : null,
                'url' => $location,
                'lastModified' => $url['lastModified'] ?? null,
            ];
        }

        return ['page' => $sitemap['page'] ?? null, 'totalPages' => $sitemap['totalPages'] ?? null, 'pages' => $pages];
    }

    /**
     * The URL path page paths start below: the language's base, moved below
     * tca_api_headless.frontendBase where the site delivers to another
     * frontend. Paths only, as a site base without host still yields
     * absolute page URLs.
     */
    private static function pageUrlBasePath(ServerRequestInterface $request): string
    {
        $site = self::site($request);
        $siteBasePath = rtrim($site->getBase()->getPath(), '/');
        $languageBasePath = rtrim(self::language($request)->getBase()->getPath(), '/');
        $frontendBase = (string)$site->getSettings()->get('tca_api_headless.frontendBase', '');
        if ($frontendBase === '' || ($languageBasePath !== $siteBasePath && !str_starts_with($languageBasePath, $siteBasePath . '/'))) {
            return $languageBasePath . '/';
        }

        return rtrim((string)parse_url($frontendBase, PHP_URL_PATH), '/') . substr($languageBasePath, \strlen($siteBasePath)) . '/';
    }

    /**
     * @param array<string, int|string|null> $query
     * @return array<string, mixed>
     */
    private function readJson(ServerRequestInterface $request, string $resource, array $query = [], bool $preview = false): array
    {
        return self::decode(self::expectOk($this->api->read($request, $resource, $query, $preview)));
    }

    private static function expectOk(ResponseInterface $response): ResponseInterface
    {
        if ($response->getStatusCode() === 200) {
            return $response;
        }

        try {
            $error = self::decode($response);
        } catch (\JsonException) {
            $error = [];
        }
        $detail = $error['hydra:description'] ?? $error['detail'] ?? $error['hydra:title'] ?? $error['title'] ?? $response->getReasonPhrase();

        throw new ToolCallFailed(\sprintf('The site answered %d: %s', $response->getStatusCode(), \is_string($detail) ? $detail : ''));
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(ResponseInterface $response): array
    {
        $data = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return \is_array($data) ? $data : [];
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function encode(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{type: 'text', text: string}
     */
    private static function text(string $text): array
    {
        return ['type' => 'text', 'text' => $text];
    }

    /**
     * @param array<string, array<string, mixed>> $properties
     * @param list<string> $required
     * @return array<string, mixed>
     */
    private static function tool(string $name, string $title, string $description, array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties, 'additionalProperties' => false];

        return [
            'name' => $name,
            'title' => $title,
            'description' => $description,
            'inputSchema' => $required === [] ? $schema : $schema + ['required' => $required],
            'annotations' => self::READ_ONLY,
        ];
    }

    private static function site(ServerRequestInterface $request): Site
    {
        $site = $request->getAttribute('site');
        \assert($site instanceof Site);

        return $site;
    }

    private static function language(ServerRequestInterface $request): SiteLanguage
    {
        $language = $request->getAttribute('language');
        \assert($language instanceof SiteLanguage);

        return $language;
    }
}
