<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Form\Domain\Model\FormDefinition;
use TYPO3\CMS\Form\Domain\Model\Renderable\RootRenderableInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent;

/**
 * A visible beforeRendering effect on both TYPO3 versions: appends a marker
 * to the label of every renderable of a form with the rendering option
 * "beforeRenderingMarker", once per call, and to the submit button label when
 * called with the form runtime; a form in previewMode gets a second marker. A
 * TYPO3 13 hook and a TYPO3 14 event listener.
 */
final class BeforeRenderingMarker
{
    public const MARKER = ' [bR]';

    public const PREVIEW_MARKER = ' [preview]';

    public function beforeRendering(mixed $formRuntime, RootRenderableInterface $renderable): void
    {
        if ($renderable instanceof FormRuntime) {
            $form = $renderable->getFormDefinition();
            if ($form->getRenderingOptions()['beforeRenderingMarker'] ?? false) {
                $form->setRenderingOption('submitButtonLabel', ($form->getRenderingOptions()['submitButtonLabel'] ?? '') . self::MARKER);
            }
            return;
        }
        $form = $renderable instanceof FormDefinition ? $renderable : (method_exists($renderable, 'getRootForm') ? $renderable->getRootForm() : null);
        if (($form?->getRenderingOptions()['beforeRenderingMarker'] ?? false) && method_exists($renderable, 'setLabel')) {
            $renderable->setLabel($renderable->getLabel() . self::MARKER);
            // Like in the form editor, a preview tells by the rendering option previewMode.
            if ($renderable instanceof FormDefinition && ($form->getRenderingOptions()['previewMode'] ?? false)) {
                $renderable->setLabel($renderable->getLabel() . self::PREVIEW_MARKER);
            }
        }
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function __invoke(BeforeRenderableIsRenderedEvent $event): void
    {
        // @phpstan-ignore class.notFound, class.notFound
        $this->beforeRendering($event->formRuntime, $event->renderable);
    }
}
