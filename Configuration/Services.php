<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Command\CleanUpFormInteractionsCommand;
use MaikSchneider\TcaApiHeadless\Command\FormHealthCommand;
use MaikSchneider\TcaApiHeadless\DependencyInjection\PageTitleProviderPass;
use MaikSchneider\TcaApiHeadless\EventListener\DescribeForms;
use MaikSchneider\TcaApiHeadless\Form\Finisher\ApiConfirmationFinisher;
use MaikSchneider\TcaApiHeadless\Form\Finisher\ApiFlashMessageFinisher;
use MaikSchneider\TcaApiHeadless\Form\Finisher\ApiRedirectFinisher;
use MaikSchneider\TcaApiHeadless\Form\Renderer\InteractionRenderer;
use MaikSchneider\TcaApiHeadless\Form\Upload\QuarantineUploadConverter;
use MaikSchneider\TcaApiHeadless\Login\PasswordRecovery;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessFormHandler;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessPasswordHandler;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessSearchHandler;
use MaikSchneider\TcaApiHeadless\OperationHandler\HeadlessSessionHandler;
use MaikSchneider\TcaApiHeadless\Search\SearchIndex;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use TYPO3\CMS\Form\Domain\Runtime\FormRuntime;

use TYPO3\CMS\FrontendLogin\Domain\Repository\FrontendUserRepository;
use TYPO3\CMS\IndexedSearch\Domain\Repository\IndexSearchRepository;

return static function (ContainerConfigurator $configurator, ContainerBuilder $containerBuilder): void {
    $containerBuilder->addCompilerPass(new PageTitleProviderPass());

    $services = $configurator->services()->defaults()->autowire()->autoconfigure()->private();

    if (class_exists(FrontendUserRepository::class)) {
        $services->load('MaikSchneider\\TcaApiHeadless\\Login\\', '../Classes/Login/*')->exclude(['../Classes/Login/LoginSettings.php']);
        // The rate limit of the felogin recovery form applies to the API too.
        $services->set(PasswordRecovery::class)->arg('$rateLimiterFactory', service('feloginPasswordRecovery.rateLimiterFactory'));
        $services->set(HeadlessSessionHandler::class)->tag('tca_api.operation_handler');
        $services->set(HeadlessPasswordHandler::class)->tag('tca_api.operation_handler');
    }

    if (class_exists(IndexSearchRepository::class)) {
        $services->set(SearchIndex::class);
        $services->set(HeadlessSearchHandler::class)->tag('tca_api.operation_handler');
    }

    if (!class_exists(FormRuntime::class)) {
        return;
    }

    $services->load('MaikSchneider\\TcaApiHeadless\\Form\\', '../Classes/Form/*')->exclude([
        '../Classes/Form/{BoundForm,InteractionResponse,UnsupportedFormConfiguration}.php',
        '../Classes/Form/Finisher/{CapturingLogger,CollectedFlashMessages,FinisherObservation,ObservedFinisher,OwnershipLost}.php',
        '../Classes/Form/Upload/{BeforeUploadLeavesQuarantineEvent,Uploads}.php',
    ]);
    $services->set(HeadlessFormHandler::class)->tag('tca_api.operation_handler');
    $services->set(DescribeForms::class);
    $services->set(CleanUpFormInteractionsCommand::class);
    $services->set(FormHealthCommand::class);
    // FormRuntime::render() gets the renderer of a form from the container; it holds the runtime it renders.
    $services->set(InteractionRenderer::class)->public()->share(false);
    // Finishers are created with GeneralUtility::makeInstance() and get their dependencies injected.
    $services->set(ApiRedirectFinisher::class)->public()->share(false);
    $services->set(ApiConfirmationFinisher::class)->public()->share(false);
    $services->set(ApiFlashMessageFinisher::class)->public()->share(false);
    // Like EXT:form's converter: created with GeneralUtility::makeInstance(), it holds the uploads of one interaction.
    $services->set(QuarantineUploadConverter::class)->public()->share(false);
};
