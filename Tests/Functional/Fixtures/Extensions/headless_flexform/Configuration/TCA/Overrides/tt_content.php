<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// flexform_teaser has a FlexFormMapping, flexform_plain a FlexForm without one.
$access = '--div--;core.form.tabs:access, --palette--;;hidden, --palette--;;access';
foreach (['flexform_teaser' => 'Teaser', 'flexform_plain' => 'Plain'] as $cType => $label) {
    ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', ['label' => $label, 'value' => $cType, 'group' => 'default']);
    $GLOBALS['TCA']['tt_content']['types'][$cType] = ['showitem' => '--palette--;;general, header, pi_flexform, ' . $access];

    $dataStructure = 'FILE:EXT:headless_flexform/Configuration/FlexForms/Teaser.xml';
    if ((new Typo3Version())->getMajorVersion() >= 14) {
        $GLOBALS['TCA']['tt_content']['types'][$cType]['columnsOverrides']['pi_flexform']['config']['ds'] = $dataStructure;
    } else {
        $GLOBALS['TCA']['tt_content']['columns']['pi_flexform']['config']['ds']['*,' . $cType] = $dataStructure;
    }
}
