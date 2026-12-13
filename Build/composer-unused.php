<?php

declare(strict_types=1);

use ComposerUnused\ComposerUnused\Configuration\Configuration;

return static function (Configuration $config): Configuration {
    $root = dirname(__DIR__);

    // TYPO3 loads these files outside the PSR-4 autoload path; scan them too.
    return $config->setAdditionalFilesFor('r3h6/workspaces-guard', [
        $root . '/ext_emconf.php',
        $root . '/ext_localconf.php',
        ...glob($root . '/Configuration/{,*/,*/*/}*.php', GLOB_BRACE),
    ]);
};
