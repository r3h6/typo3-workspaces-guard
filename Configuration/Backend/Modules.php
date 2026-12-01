<?php

use R3H6\WorkspacesGuard\Controller\OverviewController;

return [
    'web_workspacesguard' => [
        'parent' => 'web',
        'position' => ['after' => 'workspaces_admin'],
        'access' => 'user',
        'path' => '/module/web/workspaces-guard',
        'iconIdentifier' => 'workspacesguard-module',
        'labels' => 'LLL:EXT:workspaces_guard/Resources/Private/Language/locallang_mod.xlf',
        'inheritNavigationComponentFromMainModule' => false,
        'routes' => [
            '_default' => [
                'target' => OverviewController::class . '::handleRequest',
            ],
        ],
    ],
];
