<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_headlesscalendar_events' => [
        'label' => 'Events',
        'config' => [
            'type' => 'group',
            'allowed' => 'tx_headlesscalendar_event',
        ],
    ],
]);

ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', ['label' => 'Events', 'value' => 'calendar_events', 'group' => 'default']);
$GLOBALS['TCA']['tt_content']['types']['calendar_events'] = [
    'showitem' => '--palette--;;general, header, tx_headlesscalendar_events, --div--;core.form.tabs:access, --palette--;;hidden, --palette--;;access',
];
