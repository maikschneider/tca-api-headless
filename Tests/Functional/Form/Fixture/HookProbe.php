<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Form\Domain\Model\Exception\FormDefinitionConsistencyException;
use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\FormElements\FormElementInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\AbstractRenderable;
use TYPO3\CMS\Form\Domain\Model\Renderable\CompositeRenderableInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\RenderableInterface;
use TYPO3\CMS\Form\Domain\Model\Renderable\RootRenderableInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime\Lifecycle\AfterFormStateInitializedInterface;
use TYPO3\CMS\Form\Event\AfterCurrentPageIsResolvedEvent;
use TYPO3\CMS\Form\Event\AfterFormIsBuiltEvent;
use TYPO3\CMS\Form\Event\BeforeEmailFinisherInitializedEvent;
use TYPO3\CMS\Form\Event\BeforeRenderableIsAddedToFormEvent;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRemovedFromFormEvent;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;
use TYPO3\CMS\Form\Event\BeforeRenderableIsValidatedEvent;
use TYPO3\CMS\Form\Mvc\Persistence\Event\AfterFormDefinitionLoadedEvent;

/**
 * Every frontend hook of EXT:form 13 and every frontend event of EXT:form 14,
 * for the forms "probe-hooks*": each records that it ran, some leave a
 * visible effect. The form "probe-hooks-unsupported" gets an unsupported
 * element when it is built, "probe-hooks-summary" a field on its summary page,
 * "probe-hooks-variant" a variant that replaces its finishers by an
 * unsupported one for the name "unsupported".
 */
final class HookProbe implements AfterFormStateInitializedInterface
{
    /** @var array<string, true> the hooks and events that ran */
    public static array $calls = [];

    public function afterFormDefinitionLoaded(AfterFormDefinitionLoadedEvent $event): void
    {
        $definition = $event->getFormDefinition();
        if (self::isProbe((string)($definition['identifier'] ?? ''))) {
            self::$calls['AfterFormDefinitionLoaded'] = true;
            $event->setFormDefinition(['label' => 'Loaded'] + $definition);
        }
    }

    public function afterBuildingFinished(RenderableInterface $renderable): void
    {
        $form = self::formOf($renderable);
        if ($form !== null) {
            $this->built($form, 'afterBuildingFinished');
        }
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function afterFormIsBuilt(AfterFormIsBuiltEvent $event): void
    {
        // @phpstan-ignore class.notFound
        $this->built($event->form, 'AfterFormIsBuilt');
    }

    public function initializeFormElement(RenderableInterface $renderable): void
    {
        $this->added($renderable, 'initializeFormElement');
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function beforeRenderableIsAddedToForm(BeforeRenderableIsAddedToFormEvent $event): void
    {
        // @phpstan-ignore class.notFound
        $this->added($event->renderable, 'BeforeRenderableIsAddedToForm');
    }

    public function beforeRemoveFromParentRenderable(RenderableInterface $renderable): void
    {
        $this->record($renderable, 'beforeRemoveFromParentRenderable');
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function beforeRenderableIsRemovedFromForm(BeforeRenderableIsRemovedFromFormEvent $event): void
    {
        // @phpstan-ignore class.notFound
        $this->record($event->renderable, 'BeforeRenderableIsRemovedFromForm');
    }

    public function afterFormStateInitialized(FormRuntime $formRuntime): void
    {
        $this->record($formRuntime->getFormDefinition(), 'afterFormStateInitialized');
    }

    /**
     * @param array<string, mixed> $requestArguments
     */
    public function afterInitializeCurrentPage(FormRuntime $formRuntime, ?CompositeRenderableInterface $currentPage, ?CompositeRenderableInterface $lastPage, array $requestArguments): ?CompositeRenderableInterface
    {
        $this->record($formRuntime->getFormDefinition(), 'afterInitializeCurrentPage');

        return $currentPage;
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function afterCurrentPageIsResolved(AfterCurrentPageIsResolvedEvent $event): void
    {
        // @phpstan-ignore class.notFound
        $this->record($event->formRuntime->getFormDefinition(), 'AfterCurrentPageIsResolved');
    }

    /**
     * @param array<string, mixed> $requestArguments
     */
    public function afterSubmit(FormRuntime $formRuntime, RenderableInterface $renderable, mixed $value, array $requestArguments): mixed
    {
        return $this->submitted($renderable, $value, 'afterSubmit');
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function beforeRenderableIsValidated(BeforeRenderableIsValidatedEvent $event): void
    {
        // @phpstan-ignore class.notFound, class.notFound, class.notFound, class.notFound
        $event->value = $this->submitted($event->renderable, $event->value, 'BeforeRenderableIsValidated');
    }

    public function beforeRendering(FormRuntime $formRuntime, RootRenderableInterface $renderable): void
    {
        $this->record($formRuntime->getFormDefinition(), 'beforeRendering');
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function beforeRenderableIsRendered(BeforeRenderableIsRenderedEvent $event): void
    {
        // @phpstan-ignore class.notFound
        $this->record($event->formRuntime->getFormDefinition(), 'BeforeRenderableIsRendered');
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function beforeEmailFinisherInitialized(BeforeEmailFinisherInitializedEvent $event): void
    {
        // @phpstan-ignore class.notFound
        $form = $event->getFinisherContext()->getFormRuntime()->getFormDefinition();
        if ($this->record($form, 'BeforeEmailFinisherInitialized')) {
            // @phpstan-ignore class.notFound, class.notFound, class.notFound
            $event->setOptions(['subject' => 'Hooked: ' . $event->getOptions()['subject']] + $event->getOptions());
        }
    }

    private function built(FormDefinition $form, string $name): void
    {
        if (!$this->record($form, $name)) {
            return;
        }
        $form->setRenderingOption('submitButtonLabel', 'Built');
        if (str_starts_with($form->getIdentifier(), 'probe-hooks-unsupported') && $form->getElementByIdentifier('hook-text') === null) {
            $form->getPageByIndex(0)->createElement('hook-text', 'ContentElement');
        }
        if (str_starts_with($form->getIdentifier(), 'probe-hooks-summary') && $form->getElementByIdentifier('hook-note') === null) {
            $form->getPageByIndex(1)->createElement('hook-note', 'Text');
        }
        if (str_starts_with($form->getIdentifier(), 'probe-hooks-variant')) {
            $form->createVariant(['identifier' => 'hook-finishers', 'condition' => 'traverse(formValues, "name") == "unsupported"', 'finishers' => [['identifier' => 'DeleteUploads']]]);
        }
    }

    private function added(RenderableInterface $renderable, string $name): void
    {
        if ($renderable->getIdentifier() === 'hook-city' && $renderable instanceof FormElementInterface) {
            self::$calls[$name] = true;
            $renderable->setProperty('fluidAdditionalAttributes', ['placeholder' => 'Added']);
        }
    }

    private function submitted(RenderableInterface $renderable, mixed $value, string $name): mixed
    {
        if ($renderable->getIdentifier() !== 'hook-name') {
            return $value;
        }
        self::$calls[$name] = true;

        return \is_string($value) ? strtoupper($value) : $value;
    }

    private function record(RenderableInterface $renderable, string $name): bool
    {
        $form = self::formOf($renderable);
        if ($form === null || !self::isProbe($form->getIdentifier())) {
            return false;
        }
        self::$calls[$name] = true;

        return true;
    }

    private static function formOf(RenderableInterface $renderable): ?FormDefinition
    {
        if ($renderable instanceof FormDefinition) {
            return $renderable;
        }
        try {
            return $renderable instanceof AbstractRenderable ? $renderable->getRootForm() : null;
        } catch (FormDefinitionConsistencyException) {
            // Not yet added to a form.
            return null;
        }
    }

    private static function isProbe(string $identifier): bool
    {
        return str_starts_with($identifier, 'probe-hooks');
    }
}
