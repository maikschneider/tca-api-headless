<?php

declare(strict_types=1);

use MaikSchneider\TcaApi\Filter\MmFilter;
use MaikSchneider\TcaApi\Filter\RangeFilter;
use MaikSchneider\TcaApiHeadless\Processing\LinkProcessor;
use MaikSchneider\TcaApiHeadless\Processing\ResponsiveImageProcessor;
use MaikSchneider\TcaApiHeadless\Processing\RichTextProcessor;
use MaikSchneider\TcaApiHeadless\Processing\RouteProcessor;
use MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture\EventCallbacks;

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
        'image' => ['groups' => ['list', 'show'], 'processor' => ResponsiveImageProcessor::class],
        'location' => ['groups' => ['list', 'show'], 'embed' => ['columns' => ['title']]],
        // Embedded with the columns of headless_categories, the parent and its parent included.
        'categories' => ['groups' => ['list', 'show'], 'embed' => ['depth' => 3]],
    ],
    'virtualProperties' => [
        'summary' => ['column' => 'description', 'processor' => RichTextProcessor::class, 'groups' => ['list', 'show']],
        // The callback replaces the processed link with its URL.
        'bookingUrl' => [
            'column' => 'link',
            'processor' => LinkProcessor::class,
            'callback' => [EventCallbacks::class, 'bookingUrl'],
            'type' => 'string',
            'groups' => ['list', 'show'],
        ],
        // The URL of the event on the detail page the site names, through its route enhancer.
        'url' => [
            'processor' => RouteProcessor::class,
            'route' => [
                'pid' => '{$headless_calendar.detailPage}',
                'extension' => 'HeadlessCalendar',
                'plugin' => 'EventDetail',
                'controller' => 'Event',
                'action' => 'show',
                'arguments' => ['event' => '{uid}'],
            ],
            'groups' => ['list', 'show'],
        ],
    ],
    'filters' => [
        'starts_at' => RangeFilter::class,
        'categories' => MmFilter::class,
    ],
    'cache' => [
        'enabled' => true,
        'enabledSetting' => 'tca_api_headless.cache.enabled',
    ],
];
