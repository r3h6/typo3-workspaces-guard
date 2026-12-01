<?php

declare(strict_types=1);

use R3H6\WorkspacesGuard\EventListener\AddConflictFieldWizard;
use R3H6\WorkspacesGuard\Form\ConflictFieldWizard;
use R3H6\WorkspacesGuard\Hook\DataHandlerHook;
use R3H6\WorkspacesGuard\Hook\PublishGuardHook;

defined('TYPO3') or die();

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass']['workspaces_guard'] = DataHandlerHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass']['workspaces_guard'] = PublishGuardHook::class;

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1764500010] = [
    'nodeName' => AddConflictFieldWizard::RENDER_TYPE,
    'priority' => 40,
    'class' => ConflictFieldWizard::class,
];
