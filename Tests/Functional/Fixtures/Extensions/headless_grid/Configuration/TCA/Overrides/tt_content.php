<?php

declare(strict_types=1);

use B13\Container\Tca\ContainerConfiguration;
use B13\Container\Tca\Registry;
use TYPO3\CMS\Core\Utility\GeneralUtility;

defined('TYPO3') or die();

// Two columns with identifiers, and a section whose column has none.
GeneralUtility::makeInstance(Registry::class)->configureContainer(new ContainerConfiguration(
    'grid_columns',
    'Two columns',
    '',
    [[
        ['name' => 'Left', 'colPos' => 201, 'identifier' => 'left'],
        ['name' => 'Right', 'colPos' => 202, 'identifier' => 'right'],
    ]],
));
GeneralUtility::makeInstance(Registry::class)->configureContainer(new ContainerConfiguration(
    'grid_section',
    'Section',
    '',
    [[['name' => 'Content', 'colPos' => 210]]],
));
