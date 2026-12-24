<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Tests\Functional\Mcp\CredentialAttribute;

return [
    'frontend' => [
        'maikschneider/tca-api-headless-bearer-credential/attribute' => [
            'target' => CredentialAttribute::class,
            'after' => ['typo3/cms-frontend/site'],
            'before' => ['maikschneider/tca-api-headless/mcp'],
        ],
    ],
];
