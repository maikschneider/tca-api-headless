<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'Event',
        'label' => 'title',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'default_sortby' => 'starts_at',
        'delete' => 'deleted',
        'versioningWS' => true,
        'languageField' => 'sys_language_uid',
        'transOrigPointerField' => 'l10n_parent',
        'transOrigDiffSourceField' => 'l10n_diffsource',
        'translationSource' => 'l10n_source',
        'enablecolumns' => [
            'disabled' => 'hidden',
            'starttime' => 'starttime',
            'endtime' => 'endtime',
            'fe_group' => 'fe_group',
        ],
    ],
    'columns' => [
        'title' => [
            'label' => 'Title',
            'config' => ['type' => 'input', 'size' => 30, 'required' => true],
        ],
        'slug' => [
            'label' => 'URL segment',
            'config' => ['type' => 'slug', 'generatorOptions' => ['fields' => ['title']], 'eval' => 'uniqueInSite'],
        ],
        'starts_at' => [
            'label' => 'Starts at',
            'config' => ['type' => 'datetime'],
        ],
        'description' => [
            'label' => 'Description',
            'config' => ['type' => 'text', 'enableRichtext' => true],
        ],
        'link' => [
            'label' => 'Link',
            'config' => ['type' => 'link'],
        ],
        'image' => [
            'label' => 'Image',
            'config' => ['type' => 'file', 'allowed' => 'common-image-types', 'maxitems' => 1],
        ],
        'location' => [
            'label' => 'Location',
            'config' => ['type' => 'group', 'allowed' => 'tx_headlesscalendar_location'],
        ],
        'categories' => [
            'label' => 'Categories',
            'config' => ['type' => 'category'],
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'title, slug, starts_at, description, link, image, location, categories, --div--;core.form.tabs:access, hidden, starttime, endtime, fe_group'],
    ],
];
