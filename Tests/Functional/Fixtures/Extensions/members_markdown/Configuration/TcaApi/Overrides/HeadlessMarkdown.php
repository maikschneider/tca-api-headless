<?php

declare(strict_types=1);

use MaikSchneider\TcaApi\Enum\AccessRole;

$GLOBALS['TCA_API']['headless_markdown']['security'] = [
    'list' => AccessRole::FE_USER,
    'show' => AccessRole::FE_USER,
];
