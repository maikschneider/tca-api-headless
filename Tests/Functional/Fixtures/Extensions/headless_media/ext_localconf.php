<?php

declare(strict_types=1);

use MaikSchneider\TcaApiHeadless\Tests\Functional\ExtensionPoints\Fixture\OnlineMediaHelper;

defined('TYPO3') or die();

// Dailymotion has an online media provider, PeerTube has none.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['onlineMediaHelpers']['dailymotion'] = OnlineMediaHelper::class;
$GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['onlineMediaHelpers']['peertube'] = OnlineMediaHelper::class;
