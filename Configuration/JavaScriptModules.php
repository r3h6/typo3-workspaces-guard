<?php

return [
    'dependencies' => ['backend', 'core'],
    // The context menu runs in the backend's top frame, which loads only
    // import maps tagged "backend.module".
    'tags' => ['backend.module'],
    'imports' => [
        '@r3h6/workspaces-guard/' => 'EXT:workspaces_guard/Resources/Public/JavaScript/',
    ],
];
