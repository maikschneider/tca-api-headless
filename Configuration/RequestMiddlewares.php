<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Http\CrawlerHeaders;
use MaikSchneider\TcaApiHeadless\Http\MarkdownCacheHits;
use MaikSchneider\TcaApiHeadless\Http\PrivateUserResponses;
use MaikSchneider\TcaApiHeadless\Mcp\McpEndpoint;

return [
    'frontend' => [
        // Before authentication: session cookies never reach the tools.
        'maikschneider/tca-api-headless/mcp' => [
            'target' => McpEndpoint::class,
            'after' => [
                'typo3/cms-frontend/site',
                'typo3/cms-frontend/maintenance-mode',
            ],
            'before' => [
                'typo3/cms-frontend/backend-user-authentication',
                'typo3/cms-frontend/authentication',
                'typo3/cms-frontend/page-resolver',
            ],
        ],
        'maikschneider/tca-api-headless/private-user-responses' => [
            'target' => PrivateUserResponses::class,
            'before' => [
                'maikschneider/tca-api/middleware',
            ],
            'after' => [
                'typo3/cms-frontend/site',
                'typo3/cms-frontend/authentication',
            ],
        ],
        'maikschneider/tca-api-headless/crawler-headers' => [
            'target' => CrawlerHeaders::class,
            'before' => [
                'maikschneider/tca-api/middleware',
            ],
            'after' => [
                'maikschneider/tca-api-headless/private-user-responses',
            ],
        ],
        'maikschneider/tca-api-headless/markdown-cache-hits' => [
            'target' => MarkdownCacheHits::class,
            'before' => [
                'maikschneider/tca-api/middleware',
            ],
            'after' => [
                'maikschneider/tca-api-headless/crawler-headers',
            ],
        ],
    ],
];
