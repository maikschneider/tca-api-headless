<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

/**
 * Submitted values that don't fit the fields of the form: a path of no field
 * (unknown) or a value of another shape than its field's (invalid).
 *
 * @internal
 */
final class InvalidFormValues extends \RuntimeException
{
    /**
     * @param string $definitionHash the definition the values were checked against
     */
    public function __construct(public readonly bool $unknown, public readonly string $definitionHash = '')
    {
        parent::__construct($unknown ? 'Values of unknown fields.' : 'Values of another shape than their fields.', 1796050010);
    }
}
