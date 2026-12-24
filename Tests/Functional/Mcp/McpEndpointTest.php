<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Mcp;

use MaikSchneider\TcaApiHeadless\Mcp\McpServer;
use MaikSchneider\TcaApiHeadless\Tests\Functional\AbstractApiTestCase;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Testbase;

/**
 * The MCP endpoint of the site "main", turned on in its settings.yaml,
 * over pages of Markdown/markdown.csv: page 9400 with content, hidden page
 * 9406. The fixture extension bearer_credential makes Bearer test-admin a
 * credential of the backend administrator 2.
 */
final class McpEndpointTest extends AbstractApiTestCase
{
    protected array $coreExtensionsToLoad = ['seo', 'form', 'felogin', 'indexed_search'];

    protected array $testExtensionsToLoad = [
        'maikschneider/tca-api',
        'maikschneider/tca-api-headless',
        __DIR__ . '/../Fixtures/Extensions/bearer_credential',
    ];

    protected array $pathsToLinkInTestInstance = [];

    private const ENDPOINT = 'http://localhost/_mcp';

    private const MODERN = McpServer::MODERN_VERSIONS[0];

    protected function setUp(): void
    {
        parent::setUp();

        // Copied for every test: FunctionalTestCase::tearDown() removes site configurations that aren't linked.
        (new Testbase())->providePathsInTestInstance($this->instancePath, [
            'typo3conf/ext/tca_api_headless/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
        ]);
        $this->get(CacheManager::class)->getCache('core')->flush();
        foreach (['Markdown/markdown', 'sys_file_storage', 'sys_file', 'Cache/be_users', 'pages_composition', 'pages_navigation'] as $fixture) {
            $this->importCSVDataSet(__DIR__ . '/../Fixtures/' . $fixture . '.csv');
        }
    }

    #[Test]
    public function aLegacyClientInitializesWithoutASession(): void
    {
        $response = $this->post(self::ENDPOINT, self::message('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('noindex, nofollow', $response->getHeaderLine('X-Robots-Tag'));
        self::assertFalse($response->hasHeader('Mcp-Session-Id'));
        $result = $this->json($response)['result'];
        self::assertSame('2025-06-18', $result['protocolVersion']);
        self::assertSame(['tools' => ['listChanged' => false]], $result['capabilities']);
        self::assertSame(McpServer::NAME, $result['serverInfo']['name']);
        self::assertStringContainsString('in English', $result['instructions']);

        $older = $this->post(self::ENDPOINT, self::message('initialize', ['protocolVersion' => '2024-11-05']));
        self::assertSame(McpServer::LEGACY_VERSIONS[0], $this->json($older)['result']['protocolVersion']);

        $initialized = $this->post(self::ENDPOINT, ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], ['MCP-Protocol-Version' => '2025-06-18']);
        self::assertSame(202, $initialized->getStatusCode());
        self::assertSame('', (string)$initialized->getBody());

        $legacy = ['MCP-Protocol-Version' => '2025-06-18'];
        self::assertStringContainsString('"result":{}', (string)$this->post(self::ENDPOINT, self::message('ping'), $legacy)->getBody());
        $tools = $this->json($this->post(self::ENDPOINT, self::message('tools/list'), $legacy))['result']['tools'];
        self::assertSame(['get_page', 'search', 'get_navigation', 'list_pages'], array_column($tools, 'name'));
        foreach ($tools as $tool) {
            self::assertSame(['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false], $tool['annotations']);
        }
    }

    #[Test]
    public function aModernClientDiscoversTheServerAndListsTools(): void
    {
        $discover = $this->json($this->postModern('server/discover'))['result'];

        self::assertSame('complete', $discover['resultType']);
        self::assertSame([...McpServer::MODERN_VERSIONS, ...McpServer::LEGACY_VERSIONS], $discover['supportedVersions']);
        self::assertSame(['tools' => []], $discover['capabilities']);
        self::assertSame(McpServer::NAME, $discover['_meta']['io.modelcontextprotocol/serverInfo']['name']);
        self::assertSame('public', $discover['cacheScope']);
        self::assertGreaterThan(0, $discover['ttlMs']);

        $list = $this->json($this->postModern('tools/list'))['result'];
        self::assertSame(['get_page', 'search', 'get_navigation', 'list_pages'], array_column($list['tools'], 'name'));
        self::assertSame('complete', $list['resultType']);
        self::assertSame('public', $list['cacheScope']);

        $call = $this->json($this->postModern('tools/call', ['name' => 'get_page', 'arguments' => ['uid' => 9400]]))['result'];
        self::assertSame('complete', $call['resultType']);
        self::assertStringStartsWith("# Markdown\n", $call['content'][0]['text']);
    }

    #[Test]
    public function modernRequestsMustMirrorTheirBodyInTheHeaders(): void
    {
        $discover = self::message('server/discover', ['_meta' => self::meta()]);
        $call = self::message('tools/call', ['name' => 'list_pages', '_meta' => self::meta()]);
        $headers = ['MCP-Protocol-Version' => self::MODERN, 'Mcp-Method' => 'tools/call', 'Mcp-Name' => 'list_pages'];

        foreach ([
            'no version header' => [$discover, ['Mcp-Method' => 'server/discover']],
            'another version header' => [$discover, ['MCP-Protocol-Version' => '2025-11-25', 'Mcp-Method' => 'server/discover']],
            'no method header' => [$discover, ['MCP-Protocol-Version' => self::MODERN]],
            'another method header' => [$call, ['Mcp-Method' => 'tools/list'] + $headers],
            'no name header' => [$call, array_diff_key($headers, ['Mcp-Name' => true])],
            'another name header' => [$call, ['Mcp-Name' => 'search'] + $headers],
            'a legacy request with the modern version' => [self::message('tools/list'), ['MCP-Protocol-Version' => self::MODERN]],
        ] as $case => [$message, $caseHeaders]) {
            $response = $this->post(self::ENDPOINT, $message, $caseHeaders);
            self::assertSame(400, $response->getStatusCode(), $case);
            self::assertSame(-32020, $this->json($response)['error']['code'], $case);
        }

        $encoded = $this->post(self::ENDPOINT, $call, ['Mcp-Name' => '=?base64?' . base64_encode('list_pages') . '?='] + $headers);
        self::assertSame(200, $encoded->getStatusCode());
    }

    #[Test]
    public function anUnsupportedVersionIsAnsweredWithTheSupportedOnes(): void
    {
        $response = $this->post(self::ENDPOINT, self::message('server/discover', ['_meta' => self::meta('2099-01-01')]), ['MCP-Protocol-Version' => '2099-01-01', 'Mcp-Method' => 'server/discover']);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(['code' => -32022, 'message' => 'Unsupported protocol version', 'data' => ['supported' => [...McpServer::MODERN_VERSIONS, ...McpServer::LEGACY_VERSIONS], 'requested' => '2099-01-01']], $this->json($response)['error']);
        self::assertSame(400, $this->post(self::ENDPOINT, self::message('tools/list'), ['MCP-Protocol-Version' => '1999-01-01'])->getStatusCode());
    }

    #[Test]
    public function unknownMethodsAndToolsAreErrors(): void
    {
        $modern = $this->postModern('initialize');
        self::assertSame(404, $modern->getStatusCode());
        self::assertSame(-32601, $this->json($modern)['error']['code']);
        self::assertSame(-32601, $this->json($this->post(self::ENDPOINT, self::message('resources/list')))['error']['code']);
        $unknownTool = $this->post(self::ENDPOINT, self::message('tools/call', ['name' => 'delete_page']));
        self::assertSame(200, $unknownTool->getStatusCode());
        self::assertSame(-32602, $this->json($unknownTool)['error']['code']);
    }

    #[Test]
    public function getPageReadsMarkdownOrJsonByPathOrUid(): void
    {
        self::assertStringStartsWith("# Markdown\n\n> What the page is about\n", $this->callTool('get_page', ['path' => '/markdown']));
        self::assertStringStartsWith("# Markdown\n", $this->callTool('get_page', ['uid' => 9400]));
        $json = json_decode($this->callTool('get_page', ['path' => '/markdown', 'format' => 'json']), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(9400, $json['uid']);
        self::assertArrayHasKey('regions', $json);

        self::assertSame('No page at "/missing".', $this->callTool('get_page', ['path' => '/missing'], true));
        self::assertStringContainsString('answered 404', $this->callTool('get_page', ['uid' => 999999], true));
        self::assertSame('Pass either "path" or "uid".', $this->callTool('get_page', [], true));
        self::assertSame('Pass either "path" or "uid".', $this->callTool('get_page', ['path' => '/markdown', 'uid' => 9400], true));
    }

    #[Test]
    public function argumentsOutsideTheSchemaAreToolErrors(): void
    {
        self::assertSame('"uid" must be an integer from 1 to ' . PHP_INT_MAX . '.', $this->callTool('get_page', ['uid' => 0], true));
        self::assertSame('"uid" must be an integer from 1 to ' . PHP_INT_MAX . '.', $this->callTool('get_page', ['uid' => '9400'], true));
        self::assertSame('"format" must be one of: markdown, json.', $this->callTool('get_page', ['uid' => 9400, 'format' => 'html'], true));
        self::assertSame('Unknown argument "id".', $this->callTool('get_page', ['id' => 9400], true));
        self::assertSame('"q" is required.', $this->callTool('search', [], true));
        self::assertSame('"itemsPerPage" must be an integer from 1 to 50.', $this->callTool('search', ['q' => 'x', 'itemsPerPage' => 51], true));
        self::assertSame('The arguments must be an object.', $this->callTool('list_pages', [1], true));
    }

    #[Test]
    public function listPagesNavigationAndSearchReadTheSite(): void
    {
        $list = json_decode($this->callTool('list_pages'), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(1, $list['page']);
        self::assertContains(['path' => '/markdown', 'url' => 'http://localhost/markdown', 'lastModified' => $list['pages'][array_search('/markdown', array_column($list['pages'], 'path'), true)]['lastModified']], $list['pages']);

        $navigation = json_decode($this->callTool('get_navigation', ['depth' => 1]), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(1, $navigation['uid']);
        self::assertContains(9400, array_column($navigation['children'], 'uid'));
        self::assertSame(9400, json_decode($this->callTool('get_navigation', ['uid' => 9400, 'depth' => 1]), true, 512, JSON_THROW_ON_ERROR)['uid']);

        $search = json_decode($this->callTool('search', ['q' => 'Markdown', 'itemsPerPage' => 5]), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(['markdown'], array_map(strtolower(...), $search['words']));
    }

    #[Test]
    public function anonymousAgentsNeverSeeUnpublishedPages(): void
    {
        self::assertSame('No page at "/hidden-markdown".', $this->callTool('get_page', ['path' => '/hidden-markdown'], true));
        self::assertStringContainsString('answered 404', $this->callTool('get_page', ['uid' => 9406, 'format' => 'json'], true));
        self::assertNotContains(9406, array_column(json_decode($this->callTool('get_navigation', ['depth' => 1]), true, 512, JSON_THROW_ON_ERROR)['children'], 'uid'));

        // Neither the preview header nor a backend session cookie of the agent's request goes along.
        $headers = ['X-TCA-API-Preview' => '1', 'Cookie' => 'be_typo_user=anything'];
        self::assertStringContainsString('answered 404', $this->callTool('get_page', ['uid' => 9406], true, $headers));

        // Nor does a credential another middleware attached to the request.
        self::assertStringStartsWith("# Markdown\n", $this->callTool('get_page', ['uid' => 9400], false, ['X-Test-Credential' => BearerCredentialAuthenticator::TOKEN]));
    }

    #[Test]
    public function aBearerCredentialPreviewsPagesOverHttpsOnly(): void
    {
        // A base without scheme serves HTTP and HTTPS.
        $configFile = $this->instancePath . '/typo3conf/sites/main/config.yaml';
        file_put_contents($configFile, str_replace("base: 'http://localhost/'", "base: '//localhost/'", (string)file_get_contents($configFile)));
        $this->get(CacheManager::class)->getCache('core')->flush();
        $bearer = ['Authorization' => 'Bearer ' . BearerCredentialAuthenticator::TOKEN];

        self::assertStringStartsWith("# Hidden markdown\n", $this->callTool('get_page', ['uid' => 9406], false, $bearer, 'https://localhost/_mcp'));
        self::assertContains(9406, array_column(json_decode($this->callTool('get_navigation', ['depth' => 1], false, $bearer, 'https://localhost/_mcp'), true, 512, JSON_THROW_ON_ERROR)['children'], 'uid'));

        $insecure = $this->post(self::ENDPOINT, self::message('tools/list'), $bearer);
        self::assertSame(403, $insecure->getStatusCode());
        self::assertSame('Bearer credentials are accepted over HTTPS only.', $this->json($insecure)['error']['message']);
    }

    #[Test]
    public function everyLanguageHasItsOwnEndpoint(): void
    {
        $result = $this->json($this->post('http://localhost/de/_mcp', self::message('initialize', ['protocolVersion' => '2025-06-18'])))['result'];

        self::assertStringContainsString('in German', $result['instructions']);
    }

    #[Test]
    public function onlyOneJsonRpcMessagePerPostIsAnswered(): void
    {
        $get = $this->executeFrontendSubRequest(new InternalRequest(self::ENDPOINT));
        self::assertSame(405, $get->getStatusCode());
        self::assertSame('POST, OPTIONS', $get->getHeaderLine('Allow'));

        $parseError = $this->post(self::ENDPOINT, '{');
        self::assertSame(400, $parseError->getStatusCode());
        self::assertSame(-32700, $this->json($parseError)['error']['code']);
        self::assertSame(400, $this->post(self::ENDPOINT, '[' . json_encode(self::message('ping')) . ']')->getStatusCode());
        self::assertSame(-32600, $this->json($this->post(self::ENDPOINT, ['jsonrpc' => '2.0', 'id' => 1]))['error']['code']);

        $tooLarge = $this->post(self::ENDPOINT, self::message('ping', ['padding' => str_repeat('x', 70000)]));
        self::assertSame(413, $tooLarge->getStatusCode());
    }

    #[Test]
    public function browsersMayCallFromAllowedOriginsOnly(): void
    {
        $preflight = $this->executeFrontendSubRequest(
            (new InternalRequest(self::ENDPOINT))->withMethod('OPTIONS')->withHeader('Origin', 'http://localhost:6274')->withHeader('Access-Control-Request-Method', 'POST'),
        );
        self::assertSame(204, $preflight->getStatusCode());
        self::assertSame('http://localhost:6274', $preflight->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertStringContainsString('Mcp-Method', $preflight->getHeaderLine('Access-Control-Allow-Headers'));

        self::assertSame(200, $this->post(self::ENDPOINT, self::message('ping'), ['Origin' => 'http://localhost:6274'])->getStatusCode());
        $denied = $this->post(self::ENDPOINT, self::message('ping'), ['Origin' => 'https://evil.example']);
        self::assertSame(403, $denied->getStatusCode());
        self::assertFalse($denied->hasHeader('Access-Control-Allow-Origin'));
    }

    #[Test]
    public function listPagesGivesPathsBelowTheFrontendBase(): void
    {
        $settingsFile = $this->instancePath . '/typo3conf/sites/second/settings.yaml';
        file_put_contents($settingsFile, str_replace("tca_api_headless:\n", "tca_api_headless:\n  mcp:\n    enabled: true\n", (string)file_get_contents($settingsFile)));
        $this->get(CacheManager::class)->getCache('core')->flush();

        $list = json_decode($this->callTool('list_pages', [], false, [], 'http://second.localhost/_mcp'), true, 512, JSON_THROW_ON_ERROR);

        self::assertContains(['/second-child/grandchild', 'https://www.example.org/second-child/grandchild'], array_map(static fn (array $page): array => [$page['path'], $page['url']], $list['pages']));
        self::assertStringStartsWith("# Second grandchild\n", $this->callTool('get_page', ['path' => '/second-child/grandchild'], false, [], 'http://second.localhost/_mcp'));
    }

    #[Test]
    public function aSiteWithoutTheSettingHasNoEndpoint(): void
    {
        $response = $this->post('http://second.localhost/_mcp', self::message('ping'));
        $unknownPage = $this->post('http://second.localhost/_mcq', self::message('ping'));
        // Both error pages differ in their CSP nonce and request id only.
        $normalize = static fn (ResponseInterface $response): string => (string)preg_replace(['/nonce="[^"]+"/', '/Request: \w+/'], '', (string)$response->getBody());

        self::assertSame($unknownPage->getStatusCode(), $response->getStatusCode());
        self::assertSame($normalize($unknownPage), $normalize($response));
        self::assertSame(array_keys($unknownPage->getHeaders()), array_keys($response->getHeaders()));
    }

    /**
     * Calls a tool as a legacy client.
     *
     * @param array<array-key, mixed> $arguments
     * @param array<string, string> $headers
     */
    private function callTool(string $name, array $arguments = [], bool $error = false, array $headers = [], string $endpoint = self::ENDPOINT): string
    {
        $response = $this->post($endpoint, self::message('tools/call', ['name' => $name, 'arguments' => $arguments]), $headers);
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        $result = $this->json($response)['result'];
        self::assertSame($error, $result['isError'] ?? false, (string)$response->getBody());

        return $result['content'][0]['text'];
    }

    /**
     * @param array<string, mixed> $params
     */
    private function postModern(string $method, array $params = []): ResponseInterface
    {
        $headers = ['MCP-Protocol-Version' => self::MODERN, 'Mcp-Method' => $method] + (isset($params['name']) ? ['Mcp-Name' => $params['name']] : []);

        return $this->post(self::ENDPOINT, self::message($method, $params + ['_meta' => self::meta()]), $headers);
    }

    /**
     * @param array<string, mixed>|string $message
     * @param array<string, string> $headers
     */
    private function post(string $url, array|string $message, array $headers = []): ResponseInterface
    {
        $stream = new Stream('php://temp', 'rw');
        $stream->write(\is_string($message) ? $message : json_encode($message, JSON_THROW_ON_ERROR));
        $stream->rewind();
        $request = (new InternalRequest($url))
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Accept', 'application/json, text/event-stream')
            ->withBody($stream);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $this->executeFrontendSubRequest($request);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private static function message(string $method, array $params = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method] + ($params !== [] ? ['params' => $params] : []);
    }

    /**
     * @return array<string, mixed>
     */
    private static function meta(string $version = self::MODERN): array
    {
        return [
            'io.modelcontextprotocol/protocolVersion' => $version,
            'io.modelcontextprotocol/clientInfo' => ['name' => 'test', 'version' => '1'],
            'io.modelcontextprotocol/clientCapabilities' => new \stdClass(),
        ];
    }
}
