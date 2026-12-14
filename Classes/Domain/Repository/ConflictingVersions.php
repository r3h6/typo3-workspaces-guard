<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Repository;

use R3H6\WorkspacesGuard\Domain\Model\ConflictingVersion;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Service\VersionReadAccess;
use R3H6\WorkspacesGuard\Domain\Service\VersionStateService;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Versioning\VersionState as CoreVersionState;

/**
 * Finds the conflicting and unverifiable versions from their stored state.
 */
final readonly class ConflictingVersions
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
        private VersionReadAccess $versionReadAccess,
    ) {}

    /**
     * Blocked versions in the user's current workspace that the user may see.
     *
     * @return list<ConflictingVersion>
     */
    public function findFor(BackendUserAuthentication $user): array
    {
        $workspaceId = $user->workspace;
        if ($workspaceId === 0 || $user->checkWorkspace($workspaceId) === false) {
            return [];
        }
        $versions = [];
        foreach ($this->tcaSchemaFactory->all() as $schema) {
            if (!$schema->isWorkspaceAware()) {
                continue;
            }
            array_push($versions, ...$this->blockedVersions($schema->getName(), [$workspaceId], null, $user));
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
     * @param BackendUserAuthentication|null $user only versions this user may see, if given
     * @return list<ConflictingVersion>
     */
    private function blockedVersions(string $table, array $workspaceIds, ?int $liveUid = null, ?BackendUserAuthentication $user = null): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder
            ->select('uid', VersionStateRepository::COLUMN, ...$this->versionReadAccess->fieldsToCheck($table))
            ->from($table)
            ->where(
                $queryBuilder->expr()->isNotNull(VersionStateRepository::COLUMN),
                $queryBuilder->expr()->gt('t3ver_oid', 0),
                // Core turns a modified version into a delete placeholder without touching the state column.
                $queryBuilder->expr()->in('t3ver_state', $queryBuilder->createNamedParameter(
                    array_map(static fn(CoreVersionState $state): int => $state->value, VersionStateService::VERSION_STATES),
                    Connection::PARAM_INT_ARRAY
                )),
                $queryBuilder->expr()->in('t3ver_wsid', $queryBuilder->createNamedParameter($workspaceIds, Connection::PARAM_INT_ARRAY))
            );
        if ($liveUid !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq('t3ver_oid', $queryBuilder->createNamedParameter($liveUid, Connection::PARAM_INT)));
        }
        $versions = [];
        foreach ($queryBuilder->executeQuery()->iterateAssociative() as $row) {
            $state = VersionState::fromArray(json_decode((string)$row[VersionStateRepository::COLUMN], true, 512, JSON_THROW_ON_ERROR));
            if ($state->isBlocked() && ($user === null || $this->versionReadAccess->maySeeVersion($user, $table, $row))) {
                $pageId = $table === 'pages' ? (int)$row['t3ver_oid'] : (int)$row['pid'];
                $versions[] = new ConflictingVersion($table, (int)$row['t3ver_oid'], (int)$row['uid'], (int)$row['t3ver_wsid'], $pageId, $state);
            }
        }
        return $versions;
    }
}
