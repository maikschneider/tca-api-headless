<?php

declare(strict_types=1);

// Categories are only embedded in the records they are assigned to, so there is no
// endpoint to list them. Only the title and the parent leave the backend: the reverse
// relation "items" would list every categorized record of every table.
return [
    'general' => [
        'table' => 'sys_category',
        'resourceName' => 'headless_categories',
        'resourceType' => 'HeadlessCategory',
        'operations' => [],
        'enabledSetting' => 'tca_api_headless.enabled',
        'preview' => true,
    ],
    'columns' => [
        'title' => ['groups' => ['list', 'show']],
        'parent' => ['groups' => ['list', 'show']],
    ],
    'cache' => [
        'enabled' => true,
        'enabledSetting' => 'tca_api_headless.cache.enabled',
    ],
];
