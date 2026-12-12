<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * A bound form runtime with the hash of the definition it was built from: an
 * interaction is bound to the definition it began with.
 *
 * @internal
 */
final readonly class BoundForm
{
    public function __construct(
        public FormRuntime $runtime,
        public string $definitionHash,
    ) {
    }
}
