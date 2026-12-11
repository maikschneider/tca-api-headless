<?php

declare(strict_types=1);

use MaikSchneider\TcaApi\Enum\AccessRole;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

// The frontend user session of EXT:felogin: GET reads it with a login token, the collection POST logs in or out.
if (!ExtensionManagementUtility::isLoaded('felogin')) {
    return null;
}

return [
    'general' => [
        'table' => 'fe_users',
        'resourceName' => 'headless_session',
        'resourceType' => 'HeadlessSession',
        'operations' => ['list', 'create'],
        'enabledSetting' => 'tca_api_headless.login.enabled',
    ],
    // Explicit mode without a readable column: the add-on's handler answers every operation.
    'columns' => [
        'username' => ['groups' => []],
    ],
    'security' => [
        // Core's frontend user authentication checks the credentials and the request token.
        'create' => AccessRole::PUBLIC,
    ],
    'cache' => [
        'enabled' => false,
    ],
];
