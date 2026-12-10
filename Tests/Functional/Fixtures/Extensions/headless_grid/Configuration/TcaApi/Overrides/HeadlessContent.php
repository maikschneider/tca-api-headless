<?php

declare(strict_types=1);

// Container types join the catalog like any project content type.
$GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'grid_columns';
$GLOBALS['TCA_API']['headless_content']['general']['recordTypes']['include'][] = 'grid_section';
