<?php

declare(strict_types=1);

use MaikSchneider\TcaApi\Enum\AccessRole;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

// The new password of a recovery link of EXT:felogin: GET checks the link, the collection POST sets the password.
if (!ExtensionManagementUtility::isLoaded('felogin')) {
    return null;
}

return [
    'general' => [
        'table' => 'fe_users',
        'resourceName' => 'headless_password_reset',
        'resourceType' => 'HeadlessPasswordReset',
        'operations' => ['list', 'create'],
        'enabledSetting' => 'tca_api_headless.login.enabled',
    ],
    // Explicit mode without a readable column: the add-on's handler answers every operation.
    'columns' => [
        'username' => ['groups' => []],
    ],
    'security' => [
        // The secret of the recovery link authorizes the change.
        'create' => AccessRole::PUBLIC,
    ],
    'cache' => [
        'enabled' => false,
    ],
];
