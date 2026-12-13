<?php

declare(strict_types=1);

// The sitemaps of the site, see HeadlessSitemapHandler: JSON for static builds, XML
// (format=xml) for crawlers. Only JSON is stored in the response cache, whose hits are
// always JSON.
return [
    'general' => [
        'table' => 'pages',
        'resourceName' => 'headless_sitemap',
        'resourceType' => 'HeadlessSitemap',
        'operations' => ['list'],
        'enabledSetting' => 'tca_api_headless.enabled',
    ],
    // Explicit mode without a readable column: the add-on's handler answers.
    'columns' => [
        'title' => ['groups' => []],
    ],
    'cache' => [
        'enabled' => true,
        'enabledSetting' => 'tca_api_headless.cache.enabled',
        'varyByParameters' => ['sitemap'],
        'parametersToIgnore' => ['format'],
    ],
];
