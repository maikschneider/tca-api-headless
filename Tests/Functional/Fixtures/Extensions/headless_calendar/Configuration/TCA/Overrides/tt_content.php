<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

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

// Two Extbase plugins as content types: the event list with its settings, and the event detail.
ExtensionUtility::registerPlugin('HeadlessCalendar', 'Events', 'Events');
ExtensionUtility::registerPlugin('HeadlessCalendar', 'EventDetail', 'Event detail');
$flexForm = 'FILE:EXT:headless_calendar/Configuration/FlexForms/EventList.xml';
if ((new Typo3Version())->getMajorVersion() >= 14) {
    $GLOBALS['TCA']['tt_content']['types']['headlesscalendar_events']['columnsOverrides']['pi_flexform']['config']['ds'] = $flexForm;
} else {
    $GLOBALS['TCA']['tt_content']['columns']['pi_flexform']['config']['ds']['*,headlesscalendar_events'] = $flexForm;
}
ExtensionManagementUtility::addToAllTCAtypes('tt_content', 'pi_flexform', 'headlesscalendar_events', 'after:header');
