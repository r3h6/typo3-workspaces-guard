<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * Whether a user may see a workspace version and its values: access to the
 * version's workspace, select access to the table and show access to the
 * page the record is on.
 */
final readonly class VersionReadAccess
{
    public function maySee(BackendUserAuthentication $user, string $table, int $workspaceId, int $pageId): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if ($user->checkWorkspace($workspaceId) === false || !$user->check('tables_select', $table)) {
            return false;
        }
        $page = BackendUtility::getRecord('pages', $pageId);
        return $page !== null
            && $user->isInWebMount($pageId) !== null
            && $user->doesUserHaveAccess($page, Permission::PAGE_SHOW);
    }

    /**
     * @param array<string, mixed> $version
     */
    public function maySeeVersion(BackendUserAuthentication $user, string $table, array $version): bool
    {
        $pageId = $table === 'pages' ? (int)$version['t3ver_oid'] : (int)$version['pid'];
        return $this->maySee($user, $table, (int)$version['t3ver_wsid'], $pageId);
    }
}
