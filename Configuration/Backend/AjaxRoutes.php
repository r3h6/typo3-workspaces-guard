<?php

use R3H6\WorkspacesGuard\Controller\PublishSummaryController;

return [
    'workspacesguard_publish_summary' => [
        'path' => '/workspaces-guard/publish-summary',
        'target' => PublishSummaryController::class . '::handleRequest',
    ],
];
