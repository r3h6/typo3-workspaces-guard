<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Repository;

use R3H6\WorkspacesGuard\Domain\Model\ConflictingVersion;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\CMS\Core\Versioning\VersionState as CoreVersionState;

/**
 * Finds the conflicting and unverifiable versions from their stored state.
 */
final readonly class ConflictingVersions
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * Blocked versions in the workspaces the user has access to, on pages
     * the user may see.
     *
     * @return list<ConflictingVersion>
     */
    public function findFor(BackendUserAuthentication $user): array
    {
        $workspaceIds = $this->accessibleWorkspaceIds($user);
        if ($workspaceIds === []) {
            return [];
        }
        $versions = [];
        foreach ($this->tcaSchemaFactory->all() as $schema) {
            if (!$schema->isWorkspaceAware()) {
                continue;
            }
            foreach ($this->blockedVersions($schema->getName(), $workspaceIds) as $version) {
                if ($this->maySeePage($user, $version->pageId)) {
                    $versions[] = $version;
                }
            }
        }
        return $versions;
    }

    /**
     * The blocked version of a live record in one workspace.
     */
    public function findOne(string $table, int $liveUid, int $workspaceId): ?ConflictingVersion
    {
        foreach ($this->blockedVersions($table, [$workspaceId], $liveUid) as $version) {
            return $version;
        }
        return null;
    }

    /**
     * @param list<int> $workspaceIds
     * @return list<ConflictingVersion>
     */
    private function blockedVersions(string $table, array $workspaceIds, ?int $liveUid = null): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder
            ->select('uid', 'pid', 't3ver_oid', 't3ver_wsid', VersionStateRepository::COLUMN)
            ->from($table)
            ->where(
                $queryBuilder->expr()->isNotNull(VersionStateRepository::COLUMN),
                $queryBuilder->expr()->gt('t3ver_oid', 0),
                // Core turns a modified version into a delete placeholder without touching the state column.
                $queryBuilder->expr()->eq('t3ver_state', $queryBuilder->createNamedParameter(CoreVersionState::DEFAULT_STATE->value, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('t3ver_wsid', $queryBuilder->createNamedParameter($workspaceIds, Connection::PARAM_INT_ARRAY))
            );
        if ($liveUid !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('t3ver_oid', $queryBuilder->createNamedParameter($liveUid, Connection::PARAM_INT)));
        }
        $versions = [];
        foreach ($queryBuilder->executeQuery()->iterateAssociative() as $row) {
            $state = VersionState::fromArray(json_decode((string)$row[VersionStateRepository::COLUMN], true, 512, JSON_THROW_ON_ERROR));
            if ($state->isBlocked()) {
                $pageId = $table === 'pages' ? (int)$row['t3ver_oid'] : (int)$row['pid'];
                $versions[] = new ConflictingVersion($table, (int)$row['t3ver_oid'], (int)$row['uid'], (int)$row['t3ver_wsid'], $pageId, $state);
            }
        }
        return $versions;
    }

    /**
     * @return list<int>
     */
    private function accessibleWorkspaceIds(BackendUserAuthentication $user): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_workspace');
        $uids = $queryBuilder->select('uid')->from('sys_workspace')->executeQuery()->fetchFirstColumn();
        return array_values(array_filter(array_map(intval(...), $uids), static fn(int $uid): bool => $user->checkWorkspace($uid) !== false));
    }

    private function maySeePage(BackendUserAuthentication $user, int $pageId): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        $page = BackendUtility::getRecord('pages', $pageId);
        return $page !== null
            && $user->isInWebMount($pageId) !== null
            && $user->doesUserHaveAccess($page, Permission::PAGE_SHOW);
    }
}
