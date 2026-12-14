<?php

declare(strict_types=1);

// What a frontend loads once at its start, see HeadlessBootstrapHandler: the site,
// its languages, the navigations and the settings the site lists for it.
return [
    'general' => [
        'table' => 'pages',
        'resourceName' => 'headless_bootstrap',
        'resourceType' => 'HeadlessBootstrap',
        'operations' => ['list'],
        'enabledSetting' => 'tca_api_headless.enabled',
        'preview' => true,
    ],
    // Explicit mode without a readable column: the add-on's handler answers.
    'columns' => [
        'title' => ['groups' => []],
    ],
    'cache' => [
        'enabled' => true,
        'enabledSetting' => 'tca_api_headless.cache.enabled',
    ],
];
