<?php

declare(strict_types=1);

namespace MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture;

use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use TYPO3\CMS\Form\Domain\Finishers\FinisherContext;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime\Lifecycle\AfterFormStateInitializedInterface;

/**
 * Gives the Closure finisher of the form "probe-closure" its closure, the
 * only way a Closure finisher gets one: it records the name, and throws for
 * the name "fail".
 */
final class ClosureProbe implements AfterFormStateInitializedInterface
{
    /** @var list<string> the names the closure got */
    public static array $names = [];

    public function afterFormStateInitialized(FormRuntime $formRuntime): void
    {
        $form = $formRuntime->getFormDefinition();
        if (!str_starts_with($form->getIdentifier(), 'probe-closure-')) {
            return;
        }
        foreach ($form->getFinishers() as $finisher) {
            if (FormSupport::finisherIdentifier($finisher) === 'Closure') {
                $finisher->setOption('closure', static function (FinisherContext $finisherContext): void {
                    $name = (string)$finisherContext->getFormValues()['name'];
                    if ($name === 'fail') {
                        throw new \RuntimeException('The closure failed.', 1796050702);
                    }
                    self::$names[] = $name;
                });
            }
        }
    }
}
