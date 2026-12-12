<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Form\FormSupport;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\BeforeRenderingMarker;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\EndFormEarly;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\ProbeFinisher;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Core\Information\Typo3Version;

return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()->defaults()->autowire()->autoconfigure()->private();
    // Finishers are created with GeneralUtility::makeInstance() and get their dependencies injected.
    $services->set(ProbeFinisher::class)->public()->share(false);
    // Decorated rather than redefined: this package may be loaded before the add-on.
    $services->set('forms_fixture.form_support', FormSupport::class)->decorate(FormSupport::class)->arg('$additionalFinishers', [
        'Probe' => ['implementation' => ProbeFinisher::class, 'effect' => false],
    ]);
    $services->set(BeforeRenderingMarker::class)->public();
    if ((new Typo3Version())->getMajorVersion() >= 14) {
        $services->set(BeforeRenderingMarker::class . '.listener', BeforeRenderingMarker::class)->tag('event.listener', [
            'identifier' => 'forms-fixture/before-rendering-marker',
            'event' => 'TYPO3\CMS\Form\Event\BeforeRenderableIsRenderedEvent',
        ]);
        $services->set(EndFormEarly::class)->tag('event.listener', [
            'identifier' => 'forms-fixture/end-form-early',
            'event' => 'TYPO3\CMS\Form\Event\AfterCurrentPageIsResolvedEvent',
        ]);
    }
};
