<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Command\CleanUpFormInteractionsCommand;
use MaikSchneider\TcaApiHeadless\Form\Finisher\ApiRedirectFinisher;
use MaikSchneider\TcaApiHeadless\Form\Renderer\InteractionRenderer;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessFormHandler;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

return static function (ContainerConfigurator $configurator): void {
    if (!class_exists(FormRuntime::class)) {
        return;
    }

    $services = $configurator->services()->defaults()->autowire()->autoconfigure()->private();
    $services->load('MaikSchneider\\TcaApiHeadless\\Form\\', '../Classes/Form/*')->exclude([
        '../Classes/Form/{BoundForm,InteractionResponse,UnsupportedFormConfiguration}.php',
        '../Classes/Form/Finisher/{CapturingLogger,FinisherObservation,ObservedFinisher,OwnershipLost}.php',
    ]);
    $services->set(HeadlessFormHandler::class)->tag('tca_api.operation_handler');
    $services->set(CleanUpFormInteractionsCommand::class);
    // FormRuntime::render() gets the renderer of a form from the container; it holds the runtime it renders.
    $services->set(InteractionRenderer::class)->public()->share(false);
    // Finishers are created with GeneralUtility::makeInstance() and get their dependencies injected.
    $services->set(ApiRedirectFinisher::class)->public()->share(false);
};
