<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php71\Rector\FuncCall\RemoveExtraParametersRector;
use Ssch\TYPO3Rector\Set\Typo3LevelSetList;

return RectorConfig::configure()
    ->withCache(__DIR__ . '/../.Build/.rector.cache')
    ->withPaths([
        __DIR__ . '/../Build',
        __DIR__ . '/../Classes',
        __DIR__ . '/../Configuration',
        __DIR__ . '/../Tests',
        __DIR__ . '/../ext_emconf.php',
        __DIR__ . '/../ext_localconf.php',
    ])
    // Capped at PHP 8.2, the lowest supported version.
    ->withPhpSets(php82: true)
    ->withSets([Typo3LevelSetList::UP_TO_TYPO3_13])
    // TYPO3 14 requires the request argument that TYPO3 13 does not know.
    ->withSkip([
        RemoveExtraParametersRector::class => [
            __DIR__ . '/../Tests/Functional/Backend/WorkspacesModuleTest.php',
        ],
    ])
;
