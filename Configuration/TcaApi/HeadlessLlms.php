<?php

declare(strict_types=1);

// The llms.txt of the site, see HeadlessLlmsHandler: the pages of the pages sitemap and
// the API, with full=1 the Markdown of every page. Not cached: the response cache replays
// JSON only.
return [
    'general' => [
        'table' => 'pages',
        'resourceName' => 'headless_llms',
        'resourceType' => 'HeadlessLlms',
        'operations' => ['list'],
        'enabledSetting' => 'tca_api_headless.enabled',
    ],
    // Explicit mode without a readable column: the add-on's handler answers.
    'columns' => [
        'title' => ['groups' => []],
    ],
    'cache' => [
        'enabled' => false,
    ],
];
