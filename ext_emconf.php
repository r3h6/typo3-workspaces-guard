<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Workspaces Guard',
    'description' => 'Keeps live changes when publishing workspace versions and blocks conflicting publishes.',
    'category' => 'be',
    'state' => 'alpha',
    'version' => '0.1.0',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-13.4.99',
            'workspaces' => '13.4.0-13.4.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
