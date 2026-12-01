<?php

use R3H6\WorkspacesGuard\Controller\ResolveController;

return [
    'workspacesguard_resolve' => [
        'path' => '/workspaces-guard/resolve',
        'target' => ResolveController::class . '::handleRequest',
    ],
];
