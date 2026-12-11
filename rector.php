<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php71\Rector\FuncCall\RemoveExtraParametersRector;
use Ssch\TYPO3Rector\Set\Typo3LevelSetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/Classes',
        __DIR__ . '/Configuration',
    ])
    ->withPhpSets(php82: true)
    ->withSets([
        Typo3LevelSetList::UP_TO_TYPO3_13,
    ])
    ->withSkip([
        // Call the TYPO3 14 signature of a core method in a version branch.
        RemoveExtraParametersRector::class => [
            __DIR__ . '/Classes/FlexForm/FlexFormMappings.php',
            __DIR__ . '/Classes/Form/FormRuntimeFactory.php',
            __DIR__ . '/Classes/Login/PasswordRecovery.php',
        ],
    ])
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
