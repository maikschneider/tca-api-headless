<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

/**
 * The HTTP answer to a form interaction request: status, JSON body and, for
 * a run in progress, the seconds to wait before asking again.
 *
 * @internal
 */
final readonly class InteractionResponse
{
    public const PROTOCOL_VERSION = 1;

    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public int $status,
        public array $body,
        public ?int $retryAfter = null,
    ) {
    }

    public static function error(int $status, string $code): self
    {
        return new self($status, ['protocolVersion' => self::PROTOCOL_VERSION, 'status' => 'error', 'code' => $code]);
    }
}
