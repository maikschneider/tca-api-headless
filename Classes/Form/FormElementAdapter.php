<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

/**
 * Serves a form element type of another extension as a field: what the
 * element tells a frontend besides its id, type, label, description,
 * required and valuePath, which values it takes and how its value is
 * answered. EXT:form still maps and validates the value with the element's
 * processing rule and validators; errors a validator adds to a property of
 * the value answer at that path below the field's valuePath.
 *
 * One adapter per type; the type must not be one the API supports itself.
 */
#[AutoconfigureTag(FormElementAdapter::TAG)]
interface FormElementAdapter
{
    public const TAG = 'tca_api_headless.form_element_adapter';

    /**
     * The element type in the prototype, e.g. "AcmeAddress": letters and
     * digits, starting with a letter.
     */
    public function type(): string;

    /**
     * The properties of the element besides those every field has.
     *
     * @return array<string, mixed>
     */
    public function describe(FormElementInterface $element, FormRuntime $runtime): array;

    /**
     * The JSON Schema of each property describe() returns.
     *
     * @return array<string, array<string, mixed>>
     */
    public function schema(): array;

    /**
     * The JSON Schema of the value, as answered in values and as submitted.
     *
     * @return array<string, mixed>
     */
    public function valueSchema(): array;

    /**
     * The value EXT:form holds for the field as answered in values; null
     * for no value.
     */
    public function value(mixed $value): mixed;

    /**
     * The submitted value as EXT:form maps it; null if it doesn't fit the
     * field, which rejects the submission (400 invalid_values) before
     * anything is bound.
     *
     * @param mixed $value the decoded JSON, objects as \stdClass
     * @param array<string, mixed> $element the element as the page showed it
     */
    public function argument(mixed $value, array $element): mixed;
}
