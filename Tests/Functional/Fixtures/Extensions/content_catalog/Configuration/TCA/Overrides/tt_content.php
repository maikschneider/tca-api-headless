<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTCAcolumns('tt_content', [
    'tx_contentcatalog_tags' => [
        'label' => 'Tags (comma-separated)',
        'config' => ['type' => 'input', 'size' => 30],
    ],
    'tx_contentcatalog_internal' => [
        'label' => 'Internal note',
        'config' => ['type' => 'input', 'size' => 30],
    ],
    'tx_contentcatalog_categories' => [
        'label' => 'Topics',
        'config' => ['type' => 'category'],
    ],
    'tx_contentcatalog_items' => [
        'label' => 'Items',
        'config' => [
            'type' => 'inline',
            'foreign_table' => 'tx_contentcatalog_item',
            'foreign_field' => 'parentid',
            'foreign_sortby' => 'sorting',
        ],
    ],
]);

$access = '--div--;core.form.tabs:access, --palette--;;hidden, --palette--;;access';
foreach ([
    'catalog_teaser' => ['Teaser', '--palette--;;general, header, bodytext, tx_contentcatalog_tags, tx_contentcatalog_categories, tx_contentcatalog_internal, ' . $access],
    'catalog_accordion' => ['Accordion', '--palette--;;general, header, tx_contentcatalog_items, ' . $access],
] as $cType => [$label, $showitem]) {
    ExtensionManagementUtility::addTcaSelectItem('tt_content', 'CType', ['label' => $label, 'value' => $cType, 'group' => 'default']);
    $GLOBALS['TCA']['tt_content']['types'][$cType] = ['showitem' => $showitem];
}
