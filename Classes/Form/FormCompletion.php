<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Form;

use TYPO3\CMS\Core\Utility\ArrayUtility;
use TYPO3\CMS\Extbase\Error\Result;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Form\Domain\Model\FormElements\Page;
use TYPO3\CMS\Form\Domain\Model\Renderable\RenderableInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\VariableRenderableInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Domain\Runtime\FormState;

/**
 * Prepares a form whose last page was submitted for its finishers. EXT:form
 * validates the submitted page only and hands the finishers every value its
 * state ever got; the API adds three rules:
 *
 * - Every enabled page must still be valid: an answer changed later can
 *   enable fields or validators on an earlier page. The first page that is no
 *   longer valid becomes the current page again, with its errors.
 * - The finishers get the values of active fields only: those of disabled
 *   pages, sections and fields are removed from the form state, and so are
 *   their default values.
 * - No condition may depend on a removed value, or the active fields would
 *   change while the finishers run: such a form is unsupported.
 *
 * @internal
 */
final readonly class FormCompletion
{
    /**
     * @throws UnsupportedFormConfiguration before any finisher ran
     */
    public function prepare(FormRuntime $runtime): void
    {
        $form = $runtime->getFormDefinition();
        $state = $runtime->getFormState() ?? throw new \LogicException('A bound form has a state.', 1796050601);
        $submittedPage = $form->getPageByIndex($state->getLastDisplayedPageIndex());
        foreach ($form->getPages() as $page) {
            if ($page === $submittedPage || !$page->isEnabled()) {
                continue;
            }
            $result = self::validate($runtime, $state, $page);
            if ($result->hasErrors()) {
                self::reopen($runtime, $page, $result);
                return;
            }
        }

        $values = $state->getFormValues();
        $projected = $values;
        foreach ($form->getPages() as $page) {
            foreach (self::fields($page) as $field) {
                if (!self::isActive($field)) {
                    $projected = self::remove($projected, $field->getIdentifier());
                    // Finisher placeholders fall back to the default value of a field without value.
                    $form->addElementDefaultValue($field->getIdentifier(), null);
                }
            }
        }
        if ($projected === $values) {
            return;
        }
        $conditions = self::conditions($runtime);
        // FormState offers no way to remove a value; null would be a value the finishers write.
        (new \ReflectionProperty(FormState::class, 'formValues'))->setValue($state, $projected);
        if (self::conditions($runtime) !== $conditions) {
            throw new UnsupportedFormConfiguration('A condition depends on the value of a disabled field.', 1796050602);
        }
    }

    /**
     * The stored values of the active fields of a page, validated again like
     * FormRuntime validates an upload removed after its page was submitted.
     */
    private static function validate(FormRuntime $runtime, FormState $state, Page $page): Result
    {
        $result = new Result();
        foreach (self::fields($page) as $field) {
            if (!self::isActive($field)) {
                continue;
            }
            $identifier = $field->getIdentifier();
            $processingRule = $runtime->getFormDefinition()->getProcessingRule($identifier);
            $processingRule->process($state->getFormValue($identifier));
            $result->forProperty($runtime->getIdentifier() . '.' . $identifier)->merge($processingRule->getProcessingMessages());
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
     * them before each finisher: no current page, its current values.
     *
     * @return list<bool>
     */
    private static function conditions(FormRuntime $runtime): array
    {
        $resolver = (new \ReflectionMethod($runtime, 'getConditionResolver'))->invoke($runtime);
        $form = $runtime->getFormDefinition();
        $outcomes = [];
        foreach ([$form, ...$form->getRenderablesRecursively()] as $renderable) {
            if ($renderable instanceof VariableRenderableInterface) {
                foreach ($renderable->getVariants() as $variant) {
                    $outcomes[] = $variant->conditionMatches($resolver);
                }
            }
        }

        return $outcomes;
    }

    /**
     * @return list<RenderableInterface>
     */
    private static function fields(Page $page): array
    {
        return array_values(array_filter(
            $page->getElementsRecursively(),
            static fn (RenderableInterface $element): bool => \in_array($element->getType(), FormSupport::FIELDS, true),
        ));
    }

    /**
     * Enabled, and so are its sections and its page.
     */
    private static function isActive(RenderableInterface $renderable): bool
    {
        for ($current = $renderable; $current instanceof RenderableInterface; $current = $current->getParentRenderable()) {
            if (!$current->isEnabled()) {
                return false;
            }
        }

        return true;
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
