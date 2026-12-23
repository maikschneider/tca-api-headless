<?php

declare(strict_types=1);

// A page as Markdown, see HeadlessMarkdownHandler: composed like headless_pages, by uid
// or by path. Not cached: the response cache replays JSON only.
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
        'enabled' => false,
    ],
];
