<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture\EventController;
use TYPO3\CMS\Extbase\Utility\ExtensionUtility;

defined('TYPO3') or die();

// Content types on TYPO3 13 as well, where plugins default to the deprecated list_type.
ExtensionUtility::configurePlugin('HeadlessCalendar', 'Events', [EventController::class => 'list'], [], ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT);
ExtensionUtility::configurePlugin('HeadlessCalendar', 'EventDetail', [EventController::class => 'show'], [], ExtensionUtility::PLUGIN_TYPE_CONTENT_ELEMENT);
