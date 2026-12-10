<?php

declare(strict_types=1);

// The calendar events once more, with the resource type of calendar_events but
// the link and description as stored.
return [
    'general' => [
        'table' => 'tx_headlesscalendar_event',
        'resourceName' => 'calendar_feed',
        'resourceType' => 'CalendarEvent',
        'operations' => ['list'],
        'enabledSetting' => 'tca_api_headless.enabled',
    ],
    'columns' => [
        'title' => ['groups' => ['list']],
        'description' => ['groups' => ['list']],
        'link' => ['groups' => ['list']],
    ],
];
