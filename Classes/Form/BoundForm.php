<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * A bound form runtime with the hash of the definition it was built from (an
 * interaction is bound to the definition it began with) and the identifiers
 * of its fields, the values a submission may carry besides the honeypot.
 *
 * @internal
 */
final readonly class BoundForm
{
    /**
     * @param list<string> $fields
     */
    public function __construct(
        public FormRuntime $runtime,
        public string $definitionHash,
        public array $fields,
    ) {
    }
}
