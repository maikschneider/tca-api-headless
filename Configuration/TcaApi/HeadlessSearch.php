<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

// Search results of EXT:indexed_search: the collection GET searches the index of the site.
if (!ExtensionManagementUtility::isLoaded('indexed_search')) {
    return null;
}

return [
    'general' => [
        'table' => 'pages',
        'resourceName' => 'headless_search',
        'resourceType' => 'HeadlessSearch',
        'operations' => ['list'],
        'enabledSetting' => 'tca_api_headless.search.enabled',
    ],
    // Explicit mode without a readable column: the add-on's handler answers.
    'columns' => [
        'title' => ['groups' => []],
    ],
    'cache' => [
        'enabled' => false,
    ],
];
