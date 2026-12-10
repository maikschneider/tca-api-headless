<?php

declare(strict_types=1);

return [
    'ctrl' => [
        'title' => 'Location',
        'label' => 'title',
        'tstamp' => 'tstamp',
        'crdate' => 'crdate',
        'delete' => 'deleted',
        'enablecolumns' => [
            'disabled' => 'hidden',
            'starttime' => 'starttime',
            'endtime' => 'endtime',
        ],
    ],
    'columns' => [
        'title' => [
            'label' => 'Title',
            'config' => ['type' => 'input', 'size' => 30, 'required' => true],
        ],
    ],
    'types' => [
        '0' => ['showitem' => 'title, --div--;core.form.tabs:access, hidden, starttime, endtime'],
    ],
];
