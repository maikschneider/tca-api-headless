<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\BeforeRenderingMarker;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\ClosureProbe;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\EndFormEarly;
use MaikSchneider\TcaApiHeadless\Tests\Functional\Form\Fixture\HookProbe;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

// A hook of EXT:form in both TYPO3 versions.
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form']['afterFormStateInitialized'][1796050303] = HookProbe::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form']['afterFormStateInitialized'][1796050305] = ClosureProbe::class;

// TYPO3 14 discovers Configuration/Form/FormsFixture/config.yaml itself.
if ((new Typo3Version())->getMajorVersion() < 14) {
    ExtensionManagementUtility::addTypoScriptSetup(
        'plugin.tx_form.settings.yamlConfigurations.100 = EXT:forms_fixture/Configuration/Form/FormsFixture/config.yaml'
    );
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form']['beforeRendering'][1796050301] = BeforeRenderingMarker::class;
    $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form']['afterInitializeCurrentPage'][1796050302] = EndFormEarly::class;
    foreach (['afterBuildingFinished', 'initializeFormElement', 'beforeRemoveFromParentRenderable', 'afterInitializeCurrentPage', 'afterSubmit', 'beforeRendering'] as $hook) {
        $GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['ext/form'][$hook][1796050304] = HookProbe::class;
    }
}
