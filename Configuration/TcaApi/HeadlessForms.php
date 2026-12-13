<?php

declare(strict_types=1);

use MaikSchneider\TcaApi\Enum\AccessRole;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

// A form content element of EXT:form: GET begins an interaction, the collection POST submits or resumes it.
if (!ExtensionManagementUtility::isLoaded('form')) {
    return null;
}

return [
    'general' => [
        'table' => 'tt_content',
        'resourceName' => 'headless_forms',
        'resourceType' => 'HeadlessForms',
        'operations' => ['show', 'create'],
        'recordTypes' => ['form_formframework'],
        'enabledSetting' => 'tca_api_headless.forms.enabled',
        // A preview renders a page of the form, see HeadlessFormHandler.
        'preview' => true,
    ],
    'columns' => [
        'header' => ['groups' => ['show']],
    ],
    'security' => [
        // Anonymous like the form in the frontend; the interaction store and the origin policy guard it.
        'create' => AccessRole::PUBLIC,
    ],
    'cache' => [
        // Every response carries an interaction of its own.
        'enabled' => false,
    ],
];
