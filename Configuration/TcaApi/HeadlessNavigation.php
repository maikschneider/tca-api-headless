<?php

declare(strict_types=1);

return [
    'general' => [
        'table' => 'pages',
        'resourceName' => 'headless_navigation',
        'resourceType' => 'HeadlessNavigation',
        'operations' => ['show'],
        'recordTypes' => [1, 3, 4, 199],
        'enabledSetting' => 'tca_api_headless.enabled',
        'preview' => true,
    ],
    'columns' => [
        'title' => ['groups' => ['show']],
        'nav_title' => ['groups' => ['show']],
        'slug' => ['groups' => ['show']],
        'doktype' => ['groups' => ['show']],
    ],
    'cache' => [
        'enabled' => true,
        'enabledSetting' => 'tca_api_headless.cache.enabled',
        'varyByParameters' => ['depth', 'current'],
    ],
];
