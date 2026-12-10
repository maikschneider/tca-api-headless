<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form\Finisher;

/**
 * The run lost its claim on the interaction (the reaper ended it); no further
 * finisher may run.
 *
 * @internal
 */
final class OwnershipLost extends \RuntimeException
{
}
