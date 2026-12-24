<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Mcp;

/**
 * A JSON-RPC error answer, with the HTTP status it is sent with.
 *
 * @internal
 */
final class ProtocolError extends \RuntimeException
{
    public const PARSE_ERROR = -32700;
    public const INVALID_REQUEST = -32600;
    public const METHOD_NOT_FOUND = -32601;
    public const INVALID_PARAMS = -32602;
    public const HEADER_MISMATCH = -32020;
    public const UNSUPPORTED_PROTOCOL_VERSION = -32022;

    /**
     * @param array<string, mixed>|null $data
     */
    public function __construct(
        int $code,
        string $message,
        public readonly int $status = 400,
        public readonly ?array $data = null,
    ) {
        parent::__construct($message, $code);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['code' => $this->getCode(), 'message' => $this->getMessage()] + ($this->data !== null ? ['data' => $this->data] : []);
    }
}
