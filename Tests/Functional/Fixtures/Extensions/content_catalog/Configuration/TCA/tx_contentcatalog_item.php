<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'Accordion item',
        'label' => 'title',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'sortby' => 'sorting',
        'delete' => 'deleted',
        'hideTable' => true,
        'versioningWS' => true,
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'transOrigDiffSourceField' => 'l10n_diffsource',
        'translationSource' => 'l10n_source',
        'enablecolumns' => [
            'disabled' => 'hidden',
        ],
        'security' => [
            'ignorePageTypeRestriction' => true,
        ],
    ],
    'columns' => [
        'parentid' => [
            'config' => ['type' => 'passthrough'],
        ],
        'title' => [
            'label' => 'Title',
            'config' => ['type' => 'input', 'size' => 30],
        ],
        'bodytext' => [
            'label' => 'Text',
            'config' => ['type' => 'text', 'rows' => 5],
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'title, bodytext, --div--;core.form.tabs:access, hidden'],
    ],
];
