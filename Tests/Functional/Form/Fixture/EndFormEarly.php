<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use TYPO3\CMS\Form\Domain\Model\Renderable\CompositeRenderableInterface;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Event\AfterCurrentPageIsResolvedEvent;

/**
 * Leads every submission of a form with the rendering option "endEarly" past
 * its last page, whatever page the visitor asked for. A TYPO3 13 hook and a
 * TYPO3 14 event listener.
 */
final class EndFormEarly
{
    /**
     * @param array<string, mixed> $requestArguments
     */
    public function afterInitializeCurrentPage(FormRuntime $formRuntime, ?CompositeRenderableInterface $currentPage, ?CompositeRenderableInterface $lastPage, array $requestArguments): ?CompositeRenderableInterface
    {
        return self::endsEarly($formRuntime, $lastPage) ? null : $currentPage;
    }

    // @phpstan-ignore class.notFound (an event of TYPO3 14)
    public function __invoke(AfterCurrentPageIsResolvedEvent $event): void
    {
        // @phpstan-ignore class.notFound, class.notFound
        if (self::endsEarly($event->formRuntime, $event->lastDisplayedPage)) {
            // @phpstan-ignore class.notFound, class.notFound
            $event->currentPage = null;
        }
    }

    private static function endsEarly(FormRuntime $formRuntime, ?CompositeRenderableInterface $lastPage): bool
    {
        return $lastPage !== null && ($formRuntime->getFormDefinition()->getRenderingOptions()['endEarly'] ?? false) === true;
    }
}
