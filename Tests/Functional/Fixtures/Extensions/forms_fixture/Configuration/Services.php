<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Form\Upload\BeforeUploadLeavesQuarantineEvent;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\AcmeAddressAdapter;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\AcmeCrmAdapter;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\AcmeCrmFinisher;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\AuditConfirmationAdapter;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\AuditConfirmationFinisher;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\BeforeRenderingMarker;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\ContactFormOverrides;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\EndFormEarly;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\ExpireLeaseOnMove;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\HookProbe;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\OverridesFormDefinition;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\ProbeFinisher;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\ProbeFinisherAdapter;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\RejectingScanner;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Resource\Event\BeforeFileMovedEvent;
use TYPO3\CMS\Form\Mvc\Persistence\Event\AfterFormDefinitionLoadedEvent;

return static function (ContainerConfigurator $configurator): void {
    $services = $configurator->services()->defaults()->autowire()->autoconfigure()->private();
    // Finishers are created with GeneralUtility::makeInstance() and get their dependencies injected.
    $services->set(ProbeFinisher::class)->public()->share(false);
    $services->set(AcmeCrmFinisher::class)->public()->share(false);
    $services->set(AuditConfirmationFinisher::class)->public()->share(false);
    // Picked up by their interfaces' tags.
    $services->set(ProbeFinisherAdapter::class);
    $services->set(AcmeCrmAdapter::class);
    $services->set(AcmeAddressAdapter::class);
    $services->set(AuditConfirmationAdapter::class);
    $services->set(BeforeRenderingMarker::class)->public();
    $services->set(RejectingScanner::class)->tag('event.listener', [
        'identifier' => 'forms-fixture/rejecting-scanner',
        'event' => BeforeUploadLeavesQuarantineEvent::class,
    ]);
    $services->set(ExpireLeaseOnMove::class)->tag('event.listener', [
        'identifier' => 'forms-fixture/expire-lease-on-move',
        'event' => BeforeFileMovedEvent::class,
    ]);
    $services->set(ContactFormOverrides::class)->tag('event.listener', [
        'identifier' => 'forms-fixture/contact-form-overrides',
        'event' => AfterFormDefinitionLoadedEvent::class,
    ]);
    $services->set(OverridesFormDefinition::class)->tag('event.listener', [
        'identifier' => 'forms-fixture/overrides-form-definition',
        'event' => AfterFormDefinitionLoadedEvent::class,
    ]);
    $services->set(HookProbe::class)->public()->tag('event.listener', [
        'identifier' => 'forms-fixture/hook-probe-after-form-definition-loaded',
        'event' => AfterFormDefinitionLoadedEvent::class,
        'method' => 'afterFormDefinitionLoaded',
    ]);
    if ((new Typo3Version())->getMajorVersion() >= 14) {
        $hookProbe = $services->get(HookProbe::class);
        foreach ([
            'AfterFormIsBuiltEvent' => 'afterFormIsBuilt',
            'BeforeRenderableIsAddedToFormEvent' => 'beforeRenderableIsAddedToForm',
            'BeforeRenderableIsRemovedFromFormEvent' => 'beforeRenderableIsRemovedFromForm',
            'AfterCurrentPageIsResolvedEvent' => 'afterCurrentPageIsResolved',
            'BeforeRenderableIsValidatedEvent' => 'beforeRenderableIsValidated',
            'BeforeRenderableIsRenderedEvent' => 'beforeRenderableIsRendered',
            'BeforeEmailFinisherInitializedEvent' => 'beforeEmailFinisherInitialized',
        ] as $event => $method) {
            $hookProbe->tag('event.listener', ['identifier' => 'forms-fixture/hook-probe-' . $method, 'event' => 'TYPO3\CMS\Form\Event\\' . $event, 'method' => $method]);
        }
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
