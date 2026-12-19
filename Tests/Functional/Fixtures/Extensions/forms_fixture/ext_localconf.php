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

// Overrides of the overrides probe (tt_content 1727): a label override of
// core (TYPO3 14 renamed SYS/locallangXMLOverride to LANG/resourceOverrides)
// and a TypoScript override that only TYPO3 13 reads.
$overridesLabels = ['EXT:forms_fixture/Resources/Private/Language/overrides.override.xlf'];
$GLOBALS['TYPO3_CONF_VARS']['SYS']['locallangXMLOverride']['EXT:forms_fixture/Resources/Private/Language/overrides.xlf'] = $overridesLabels;
$GLOBALS['TYPO3_CONF_VARS']['LANG']['resourceOverrides']['EXT:forms_fixture/Resources/Private/Language/overrides.xlf'] = $overridesLabels;
ExtensionManagementUtility::addTypoScriptSetup(
    'plugin.tx_form.settings.formDefinitionOverrides.probe-overrides.renderables.0.renderables.0.label = Full name'
);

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
