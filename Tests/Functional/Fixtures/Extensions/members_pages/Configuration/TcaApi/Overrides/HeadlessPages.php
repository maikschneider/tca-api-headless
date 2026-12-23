<?php

declare(strict_types=1);

use MaikSchneider\TcaApi\Enum\AccessRole;

$GLOBALS['TCA_API']['headless_pages']['general']['preview'] = false;
$GLOBALS['TCA_API']['headless_pages']['security'] = [
    'list' => [AccessRole::FE_GROUP, [2]],
    'show' => AccessRole::FE_USER,
];
