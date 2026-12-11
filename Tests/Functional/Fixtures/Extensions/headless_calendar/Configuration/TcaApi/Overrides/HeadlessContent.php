<?php

declare(strict_types=1);

// A content type that shows the events an editor selects, embedded with the
// columns of the calendar_events resource, their locations and their categories
// with two levels of parents.
$GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'calendar_events';
$GLOBALS['TCA_API']['headless_content']['columns'] += [
    'tx_headlesscalendar_events' => ['groups' => ['list', 'show'], 'embed' => ['depth' => 4]],
];
