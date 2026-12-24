<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Mcp;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

/**
 * Answers one JSON-RPC message of the MCP endpoint, without state between
 * requests, for both eras of the protocol:
 *
 * - Modern clients (2026-07-28) send their protocol version with every
 *   request, mirrored in headers that must match the body.
 * - Legacy clients (2025-03-26 to 2025-11-25) start with initialize; no
 *   session is assigned, so every later request stands on its own as well.
 *
 * Only tools are offered, so nothing is ever sent to the client unasked.
 *
 * @see https://modelcontextprotocol.io/specification/2026-07-28/basic/versioning
 *
 * @internal
 */
final readonly class McpServer
{
    public const NAME = 'tca-api-headless';

    /** Newest first. */
    public const MODERN_VERSIONS = ['2026-07-28'];

    /** Newest first; requests of these clients without the version header are 2025-03-26. */
    public const LEGACY_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private const META_PROTOCOL_VERSION = 'io.modelcontextprotocol/protocolVersion';

    /** List results of a modern client may be cached that long: they change with a deployment only. */
    private const LIST_TTL_MS = 3600000;

    public function __construct(
        private SiteTools $tools,
    ) {
    }

    /**
     * @param array<array-key, mixed> $message a decoded JSON object
     * @return array{int, array<string, mixed>|null} the HTTP status and the answer, null for none
     */
    public function answer(array $message, ServerRequestInterface $request): array
    {
        $id = $message['id'] ?? null;
        if (!\is_string($id) && !\is_int($id)) {
            $id = null;
        }
        try {
            if (($message['jsonrpc'] ?? null) !== '2.0' || !\is_string($message['method'] ?? null)) {
                throw new ProtocolError(ProtocolError::INVALID_REQUEST, 'Invalid Request');
            }
            if (!\array_key_exists('id', $message)) {
                // Notifications (initialized, cancelled) need no answer.
                return [202, null];
            }
            if ($id === null) {
                throw new ProtocolError(ProtocolError::INVALID_REQUEST, 'The id must be a string or an integer.');
            }
            $params = $message['params'] ?? [];
            if (!\is_array($params)) {
                throw new ProtocolError(ProtocolError::INVALID_PARAMS, 'The params must be an object.');
            }
            $meta = $params['_meta'] ?? null;
            $result = \is_array($meta) && \array_key_exists(self::META_PROTOCOL_VERSION, $meta)
                ? $this->answerModern($message['method'], $params, $meta[self::META_PROTOCOL_VERSION], $request)
                : $this->answerLegacy($message['method'], $params, $request);
        } catch (ProtocolError $error) {
            return [$error->status, ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error->toArray()]];
        }

        return [200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? new \stdClass() : $result]];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<string, mixed>
     */
    private function answerModern(string $method, array $params, mixed $version, ServerRequestInterface $request): array
    {
        if ($request->getHeaderLine('MCP-Protocol-Version') !== $version) {
            throw new ProtocolError(ProtocolError::HEADER_MISMATCH, 'Header mismatch: MCP-Protocol-Version does not match the protocol version of the request.');
        }
        if (!\in_array($version, self::MODERN_VERSIONS, true)) {
            throw new ProtocolError(ProtocolError::UNSUPPORTED_PROTOCOL_VERSION, 'Unsupported protocol version', 400, ['supported' => self::supportedVersions(), 'requested' => $version]);
        }
        if ($request->getHeaderLine('Mcp-Method') !== $method) {
            throw new ProtocolError(ProtocolError::HEADER_MISMATCH, 'Header mismatch: Mcp-Method does not match the method of the request.');
        }
        if ($method === 'tools/call' && self::decodeHeader($request->getHeaderLine('Mcp-Name')) !== ($params['name'] ?? null)) {
            throw new ProtocolError(ProtocolError::HEADER_MISMATCH, 'Header mismatch: Mcp-Name does not match the name of the tool.');
        }

        $result = match ($method) {
            'server/discover' => [
                'supportedVersions' => self::supportedVersions(),
                'capabilities' => ['tools' => new \stdClass()],
                'instructions' => $this->tools->instructions($request),
                'ttlMs' => self::LIST_TTL_MS,
                'cacheScope' => 'public',
            ],
            'tools/list' => ['tools' => $this->tools->definitions(), 'ttlMs' => self::LIST_TTL_MS, 'cacheScope' => 'public'],
            'tools/call' => $this->callTool($params, $request),
            default => throw new ProtocolError(ProtocolError::METHOD_NOT_FOUND, 'Method not found', 404),
        };

        return ['resultType' => 'complete'] + $result + ['_meta' => ['io.modelcontextprotocol/serverInfo' => self::serverInfo()]];
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<string, mixed>
     */
    private function answerLegacy(string $method, array $params, ServerRequestInterface $request): array
    {
        $version = $request->getHeaderLine('MCP-Protocol-Version');
        if ($method !== 'initialize' && $version !== '' && !\in_array($version, self::LEGACY_VERSIONS, true)) {
            throw \in_array($version, self::MODERN_VERSIONS, true)
                ? new ProtocolError(ProtocolError::HEADER_MISMATCH, 'Header mismatch: the request lacks the protocol version in its _meta.')
                : new ProtocolError(ProtocolError::UNSUPPORTED_PROTOCOL_VERSION, 'Unsupported protocol version', 400, ['supported' => self::supportedVersions(), 'requested' => $version]);
        }

        // Clients of these versions take any status but 200 for a broken transport.
        try {
            return match ($method) {
                'initialize' => [
                    'protocolVersion' => \in_array($params['protocolVersion'] ?? null, self::LEGACY_VERSIONS, true) ? $params['protocolVersion'] : self::LEGACY_VERSIONS[0],
                    'capabilities' => ['tools' => ['listChanged' => false]],
                    'serverInfo' => self::serverInfo(),
                    'instructions' => $this->tools->instructions($request),
                ],
                'ping' => [],
                'tools/list' => ['tools' => $this->tools->definitions()],
                'tools/call' => $this->callTool($params, $request),
                default => throw new ProtocolError(ProtocolError::METHOD_NOT_FOUND, 'Method not found'),
            };
        } catch (ProtocolError $error) {
            throw new ProtocolError($error->getCode(), $error->getMessage(), 200, $error->data);
        }
    }

    /**
     * @param array<array-key, mixed> $params
     * @return array<string, mixed>
     */
    private function callTool(array $params, ServerRequestInterface $request): array
    {
        if (!\is_string($params['name'] ?? null)) {
            throw new ProtocolError(ProtocolError::INVALID_PARAMS, 'The name of the tool is missing.');
        }

        return $this->tools->call($params['name'], $params['arguments'] ?? null, $request);
    }

    /**
     * Header values that aren't plain ASCII arrive Base64-encoded between the sentinels.
     */
    private static function decodeHeader(string $value): string
    {
        if (preg_match('/^=\?base64\?(.*)\?=$/', $value, $matches) === 1) {
            return (string)base64_decode($matches[1], true);
        }

        return $value;
    }

    /**
     * @return list<string>
     */
    private static function supportedVersions(): array
    {
        return [...self::MODERN_VERSIONS, ...self::LEGACY_VERSIONS];
    }

    /**
     * @return array{name: string, title: string, version: string}
     */
    private static function serverInfo(): array
    {
        return ['name' => self::NAME, 'title' => 'TCA API Headless', 'version' => ExtensionManagementUtility::getExtensionVersion('tca_api_headless')];
    }
}
