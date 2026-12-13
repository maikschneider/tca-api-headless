<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use MaikSchneider\TcaApiHeadless\Form\Upload\FormUploads;
use TYPO3\CMS\Core\ExpressionLanguage\Resolver;
use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Extbase\Error\Error;
use TYPO3\CMS\Extbase\Error\Result;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Model\Renderable\RenderableInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\RenderableVariant;
use TYPO3\CMS\Form\Domain\Model\Renderable\RenderableVariantInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\VariableRenderableInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Domain\Runtime\FormState;

/**
 * Prepares a form whose last page was submitted for its finishers. EXT:form
 * applies the variants before the submitted values enter its state, validates
 * the submitted page only and hands the finishers every value its state ever
 * got. The API applies the variants again first, like FormRuntime does before
 * each finisher, and adds four rules:
 *
 * - Every enabled page must still be valid: an answer changed later can
 *   enable fields or validators on an earlier page. The first page that is no
 *   longer valid becomes the current page again, with its errors.
 * - Every uploaded file of an enabled field must pass the listeners of
 *   BeforeUploadLeavesQuarantineEvent; the page of the first field with a
 *   rejected file becomes the current page again.
 * - The finishers get the values of active fields only: those of disabled
 *   pages, sections and fields are removed from the form state and from the
 *   submitted values, and so are their default values.
 * - No condition may depend on a removed value, or the active fields would
 *   change while the finishers run: such a form is unsupported.
 *
 * @internal
 */
final readonly class FormCompletion
{
    /** The error code of a file a listener of BeforeUploadLeavesQuarantineEvent rejected. */
    public const UPLOAD_REJECTED = 1796050703;

    public function __construct(private FormUploads $formUploads, private FormSupport $formSupport)
    {
    }

    /**
     * @throws UnsupportedFormConfiguration before any finisher ran
     */
    public function prepare(FormRuntime $runtime): void
    {
        $form = $runtime->getFormDefinition();
        $state = $runtime->getFormState() ?? throw new \LogicException('A bound form has a state.', 1796050601);
        // EXT:form applied the variants before the submitted values entered the state: apply them
        // again on the values the finishers get, like FormRuntime does before each finisher.
        // The finishers stay those of binding: FormRuntime runs those, while a variant applied
        // again creates new ones that never run.
        $finishers = $form->getFinishers();
        $resolver = self::resolver($runtime);
        foreach (self::variants($runtime) as $variant) {
            if ($variant->conditionMatches($resolver)) {
                $variant->apply();
            }
        }
        $form->setOptions(['finishers' => []], true);
        foreach ($finishers as $finisher) {
            $form->addFinisher($finisher);
        }

        foreach ($form->getPages() as $page) {
            if (!$page->isEnabled()) {
                continue;
            }
            // The submitted page too: the variants applied again can add validators to it.
            $result = self::validate($runtime, $state, $page);
            if ($result->hasErrors()) {
                self::reopen($runtime, $page, $result);
                return;
            }
        }
        $rejected = $this->formUploads->scan($runtime);
        if ($rejected !== null) {
            [$page, $field, $message] = $rejected;
            $result = new Result();
            $result->forProperty($runtime->getIdentifier() . '.' . $field->getIdentifier())->addError(new Error($message, self::UPLOAD_REJECTED));
            self::reopen($runtime, $page, $result);
            return;
        }

        $conditions = self::conditions($runtime);
        $values = $state->getFormValues();
        $arguments = $runtime->getRequest()->getArguments();
        $inactive = [];
        foreach ($form->getPages() as $page) {
            foreach ($this->fields($page) as $field) {
                if (!FormSupport::isActive($field)) {
                    $inactive[] = $field->getIdentifier();
                    $values = self::remove($values, $field->getIdentifier());
                    $arguments = self::remove($arguments, $field->getIdentifier());
                    // Finisher placeholders fall back to the default value of a field without value.
                    $form->addElementDefaultValue($field->getIdentifier(), null);
                }
            }
        }
        // FormState offers no way to remove a value; null would be a value the finishers write.
        (new \ReflectionProperty(FormState::class, 'formValues'))->setValue($state, $values);
        // Conditions read the submitted values over the state, those of disabled fields too.
        (new \ReflectionProperty(FormRuntime::class, 'request'))->setValue($runtime, $runtime->getRequest()->withArguments($arguments));
        if (self::conditions($runtime) !== $conditions) {
            throw new UnsupportedFormConfiguration('A condition depends on the value of a disabled field.', 1796050602);
        }
        if (self::defaultsReturn($runtime, $inactive)) {
            throw new UnsupportedFormConfiguration('A variant sets the default value of a disabled field.', 1796050605);
        }
    }

    /**
     * The stored values of the active fields of a page, validated again like
     * FormRuntime validates an upload removed after its page was submitted.
     */
    private static function validate(FormRuntime $runtime, FormState $state, Page $page): Result
    {
        $result = new Result();
        $processingRules = $runtime->getFormDefinition()->getProcessingRules();
        // Like FormRuntime::mapAndValidatePage(): every enabled element with a processing rule, sections too.
        foreach ($page->getElementsRecursively() as $element) {
            $identifier = $element->getIdentifier();
            if (!FormSupport::isActive($element) || !isset($processingRules[$identifier])) {
                continue;
            }
            $processingRules[$identifier]->process($state->getFormValue($identifier));
            $result->forProperty($runtime->getIdentifier() . '.' . $identifier)->merge($processingRules[$identifier]->getProcessingMessages());
        }

        return $result;
    }

    /**
     * The page answers next, with the errors of its fields.
     */
    private static function reopen(FormRuntime $runtime, Page $page, Result $result): void
    {
        $parameters = $runtime->getRequest()->getAttribute('extbase');
        if (!$parameters instanceof ExtbaseRequestParameters) {
            throw new \LogicException('A bound form has Extbase request parameters.', 1796050603);
        }
        $parameters->setOriginalRequestMappingResults($result);
        $runtime->overrideCurrentPage($page->getIndex());
    }

    /**
     * The outcome of every condition, evaluated the way FormRuntime evaluates
     * them before the finishers and before each of them: conditions can read
     * the identifier of the finisher.
     *
     * @return list<bool>
     */
    private static function conditions(FormRuntime $runtime): array
    {
        $outcomes = [];
        self::inFinisherContexts($runtime, static function (Resolver $resolver) use ($runtime, &$outcomes): void {
            foreach (self::variants($runtime) as $variant) {
                $outcomes[] = $variant->conditionMatches($resolver);
            }
        });

        return $outcomes;
    }

    /**
     * Whether a variant FormRuntime applies before a finisher would give a
     * disabled field a default value again; nothing is applied.
     *
     * @param list<string> $identifiers
     */
    private static function defaultsReturn(FormRuntime $runtime, array $identifiers): bool
    {
        $options = new \ReflectionProperty(RenderableVariant::class, 'options');
        $returns = false;
        self::inFinisherContexts($runtime, static function (Resolver $resolver) use ($runtime, $identifiers, $options, &$returns): void {
            foreach ($runtime->getFormDefinition()->getRenderablesRecursively() as $renderable) {
                if (!$renderable instanceof VariableRenderableInterface || !\in_array($renderable->getIdentifier(), $identifiers, true)) {
                    continue;
                }
                foreach ($renderable->getVariants() as $variant) {
                    $returns = $returns || ($variant instanceof RenderableVariant
                        && $variant->conditionMatches($resolver)
                        && \array_key_exists('defaultValue', (array)$options->getValue($variant)));
                }
            }
        });

        return $returns;
    }

    /**
     * @param callable(Resolver): void $evaluate called with no current finisher, then for each finisher
     */
    private static function inFinisherContexts(FormRuntime $runtime, callable $evaluate): void
    {
        $currentFinisher = new \ReflectionProperty(FormRuntime::class, 'currentFinisher');
        foreach ([null, ...$runtime->getFormDefinition()->getFinishers()] as $finisher) {
            $currentFinisher->setValue($runtime, $finisher);
            $evaluate(self::resolver($runtime));
        }
        $currentFinisher->setValue($runtime, null);
    }

    /**
     * The resolver of FormRuntime, with no current page and the current values.
     */
    private static function resolver(FormRuntime $runtime): Resolver
    {
        $resolver = (new \ReflectionMethod($runtime, 'getConditionResolver'))->invoke($runtime);

        return $resolver instanceof Resolver ? $resolver : throw new \LogicException('FormRuntime resolves conditions with a Resolver.', 1796050604);
    }

    /**
     * The variants of the form and its renderables, in the order FormRuntime applies them.
     *
     * @return list<RenderableVariantInterface>
     */
    private static function variants(FormRuntime $runtime): array
    {
        $form = $runtime->getFormDefinition();
        $variants = [];
        foreach ([$form, ...$form->getRenderablesRecursively()] as $renderable) {
            if ($renderable instanceof VariableRenderableInterface) {
                $variants = [...$variants, ...array_values($renderable->getVariants())];
            }
        }

        return $variants;
    }

    /**
     * @return list<RenderableInterface>
     */
    private function fields(Page $page): array
    {
        return array_values(array_filter(
            $page->getElementsRecursively(),
            fn (RenderableInterface $element): bool => $this->formSupport->isField($element->getType()),
        ));
    }

    /**
     * The values without the one at the value path of a field, and without the
     * objects that held only it.
     *
     * @param array<array-key, mixed> $values
     * @return array<array-key, mixed>
     */
    private static function remove(array $values, string $identifier): array
    {
        $path = FormValues::path($identifier);
        for ($depth = \count($path); $depth > 0; $depth--) {
            $segments = implode('.', \array_slice($path, 0, $depth));
            if (!ArrayUtility::isValidPath($values, $segments, '.')) {
                return $values;
            }
            $value = ArrayUtility::getValueByPath($values, $segments, '.');
            if ($depth < \count($path) && $value !== []) {
                return $values;
            }
            $values = ArrayUtility::removeByPath($values, $segments, '.');
        }

        return $values;
    }
}
