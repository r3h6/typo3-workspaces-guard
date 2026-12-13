<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

ExtensionManagementUtility::addTCAcolumns('sys_workspace', [
    'tx_workspacesguard_allow_conflicts' => [
        'label' => 'LLL:EXT:workspaces_guard/Resources/Private/Language/locallang_db.xlf:sys_workspace.tx_workspacesguard_allow_conflicts',
        'description' => 'LLL:EXT:workspaces_guard/Resources/Private/Language/locallang_db.xlf:sys_workspace.tx_workspacesguard_allow_conflicts.description',
        'config' => [
            'type' => 'check',
            'renderType' => 'checkboxToggle',
            'default' => 0,
        ],
    ],
]);
ExtensionManagementUtility::addToAllTCAtypes('sys_workspace', 'tx_workspacesguard_allow_conflicts', '', 'after:publish_access');
