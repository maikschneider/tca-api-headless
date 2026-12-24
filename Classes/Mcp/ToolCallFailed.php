<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Mcp;

/**
 * A tool call that can't be answered, reported to the agent as the tool's
 * error result.
 *
 * @internal
 */
final class ToolCallFailed extends \RuntimeException
{
}
