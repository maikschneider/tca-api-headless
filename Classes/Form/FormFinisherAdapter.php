<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;
use TYPO3\CMS\Form\Domain\Finishers\FinisherInterface;

/**
 * Serves a finisher of another extension: how a run of it is judged and
 * what the completion answers of it. The finisher runs natively, in its
 * order; a cancellation of the chain completes the form like in EXT:form.
 *
 * One adapter per finisher identifier; the identifier must not be one the
 * API supports itself.
 */
#[AutoconfigureTag(FormFinisherAdapter::TAG)]
interface FormFinisherAdapter
{
    public const TAG = 'tca_api_headless.form_finisher_adapter';

    /**
     * The identifier in the prototype's finishersDefinition, e.g. "AcmeCrm":
     * letters and digits, starting with a letter.
     */
    public function identifier(): string;

    /**
     * The class the prototype must implement the finisher with.
     *
     * @return class-string<FinisherInterface>
     */
    public function implementation(): string;

    /**
     * Whether a run that returns leaves an effect, like a record, a mail or
     * a call to another system: a later failure is then "partial".
     */
    public function hasEffect(): bool;

    /**
     * What the completion answers as the result of a run that returned,
     * typically from the finisher's variables; null for none, the run is
     * listed all the same. Never secrets or raw responses of other systems.
     *
     * @return array<string, mixed>|null
     */
    public function result(FinisherContext $finisherContext): ?array;

    /**
     * The JSON Schema of result(); null if it never answers one.
     *
     * @return array<string, mixed>|null
     */
    public function resultSchema(): ?array;
}
