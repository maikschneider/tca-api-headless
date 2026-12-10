<?php

declare(strict_types=1);

// A content type that shows the events an editor selects, embedded with the
// columns of the calendar_events resource and their locations.
$GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'calendar_events';
$GLOBALS['TCA_API']['headless_content']['columns'] += [
    'tx_headlesscalendar_events' => ['groups' => ['list', 'show'], 'embed' => ['depth' => 2]],
];
