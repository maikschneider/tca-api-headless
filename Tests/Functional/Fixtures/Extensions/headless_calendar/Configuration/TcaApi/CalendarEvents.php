<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Processing\LinkProcessor;
use MaikSchneider\TcaApiHeadless\Processing\RichTextProcessor;

// An own resource that joins the headless sites: served where tca_api_headless.enabled
// is on, cached where tca_api_headless.cache.enabled is on, previewed like pages.
return [
    'general' => [
        'table' => 'tx_headlesscalendar_event',
        'resourceName' => 'calendar_events',
        'resourceType' => 'CalendarEvent',
        'operations' => ['list', 'show'],
        'enabledSetting' => 'tca_api_headless.enabled',
        'preview' => true,
    ],
    'columns' => [
        'title' => ['groups' => ['list', 'show']],
        'starts_at' => ['groups' => ['list', 'show']],
        'description' => ['groups' => ['list', 'show'], 'processor' => RichTextProcessor::class],
        'link' => ['groups' => ['list', 'show'], 'processor' => LinkProcessor::class],
        'location' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title']]],
    ],
    'cache' => [
        'enabled' => true,
        'enabledSetting' => 'tca_api_headless.cache.enabled',
    ],
];
