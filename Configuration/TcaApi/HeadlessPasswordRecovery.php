<?php

declare(strict_types=1);

use MaikSchneider\TcaApi\Enum\AccessRole;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

// Password recovery of EXT:felogin: the collection POST sends the recovery mail. Nothing is created in fe_users.
if (!ExtensionManagementUtility::isLoaded('felogin')) {
    return null;
}

return [
    'general' => [
        'table' => 'fe_users',
        'resourceName' => 'headless_password_recovery',
        'resourceType' => 'HeadlessPasswordRecovery',
        'operations' => ['create'],
        'enabledSetting' => 'tca_api_headless.login.enabled',
    ],
    // Explicit mode without a readable column: the add-on's handler answers every operation.
    'columns' => [
        'username' => ['groups' => []],
    ],
    'security' => [
        // Anonymous like the recovery form; the answer never tells whether an account exists.
        'create' => AccessRole::PUBLIC,
    ],
    'cache' => [
        'enabled' => false,
    ],
];
