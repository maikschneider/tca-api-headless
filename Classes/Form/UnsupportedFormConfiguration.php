<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

/**
 * A form definition the API does not serve. Raised before anything is bound or run.
 *
 * @internal
 */
final class UnsupportedFormConfiguration extends \RuntimeException
{
}
