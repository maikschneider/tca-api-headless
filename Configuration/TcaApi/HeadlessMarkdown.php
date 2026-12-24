<?php

declare(strict_types=1);

// A page as Markdown, see HeadlessMarkdownHandler: composed like headless_pages, by uid
// or by path, and cached with its tags and expiry.
return [
    'general' => [
        'table' => 'pages',
        'resourceName' => 'headless_markdown',
        'resourceType' => 'HeadlessMarkdown',
        'operations' => ['list', 'show'],
        'recordTypes' => [1, 3, 4],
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
        // The path lookup (list) is answered by the path parameter.
        'varyByParameters' => ['path'],
    ],
];
