<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\ComparableFields;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\RecordValues;
use R3H6\WorkspacesGuard\Domain\Repository\VersionHistory;
use R3H6\WorkspacesGuard\Domain\Repository\VersionStateRepository;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Versioning\VersionState as CoreVersionState;

/**
 * Keeps the conflict state of workspace versions of existing live records
 * current, moved ones included. New records, delete placeholders and
 * versions whose live record is gone have no state.
 */
final readonly class VersionStateService
{
    /**
     * Core turns a changed version into a move pointer when it is moved; the
     * moved fields (pid, sorting) are no comparable fields.
     */
    public const VERSION_STATES = [CoreVersionState::DEFAULT_STATE, CoreVersionState::MOVE_POINTER];

    public function __construct(
        private ComparableFieldsFactory $comparableFieldsFactory,
        private RecordValues $recordValues,
        private VersionHistory $versionHistory,
        private VersionStateRepository $versionStateRepository,
        private ConflictDetector $conflictDetector,
        private ConnectionPool $connectionPool,
        private Context $context,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * Comparable values of a record, taken before a write to detect what the
     * write changed.
     *
     * @return array<string, string|null>
     */
    public function snapshot(string $table, int $uid): array
    {
        return $this->recordValues->of($table, $uid, $this->comparableFieldsFactory->forTable($table));
    }

    /**
     * Records the written fields whose value the write in the workspace
     * changed, with their value from before the write as original, and
     * recomputes the state. Other fields DataHandler normalized while
     * creating the version are no workspace changes.
     *
     * @param array<string, string|null> $before snapshot of the version, or of the live record if the write created the version
     * @param list<string> $writtenFields
     */
    public function recordChanges(string $table, int $versionUid, array $before, array $writtenFields, bool $createdByWrite): ?VersionState
    {
        $version = $this->versioningFields($table, $versionUid);
        if (!$this->isVersionOfExistingRecord($table, $version)) {
            return null;
        }
        $fields = $this->comparableFieldsFactory->forTable($table);
        $versionValues = $this->recordValues->of($table, $versionUid, $fields);
        $liveValues = $this->recordValues->of($table, (int)$version['t3ver_oid'], $fields);
        $changed = $createdByWrite ? [] : $this->knownChanges($table, $versionUid, $fields, $versionValues, $liveValues);
        if ($changed !== null) {
            foreach (array_intersect($fields->names(), $writtenFields) as $field) {
                if (!array_key_exists($field, $changed) && $before[$field] !== $versionValues[$field]) {
                    $changed[$field] = $before[$field];
                }
            }
        }
        return $this->detectAndSave($table, $versionUid, $versionValues, $liveValues, $changed, $fields);
    }

    /**
     * Sets the original value of resolved fields, so the workspace value is
     * a change on top of the given (current live) value. For a version with
     * unknown changes the resolved fields become its known changes.
     *
     * @param array<string, string|null> $originals field => new original value
     */
    public function rebase(string $table, int $versionUid, array $originals): ?VersionState
    {
        $version = $this->versioningFields($table, $versionUid);
        if (!$this->isVersionOfExistingRecord($table, $version)) {
            return null;
        }
        $fields = $this->comparableFieldsFactory->forTable($table);
        $versionValues = $this->recordValues->of($table, $versionUid, $fields);
        $liveValues = $this->recordValues->of($table, (int)$version['t3ver_oid'], $fields);
        $changed = $this->versionStateRepository->find($table, $versionUid)?->changed;
        $changed = $changed === null ? $originals : array_replace($changed, $originals);
        return $this->detectAndSave($table, $versionUid, $versionValues, $liveValues, $changed, $fields);
    }

    /**
     * Recomputes the state of a version from its recorded changes and the
     * current rows.
     */
    public function recompute(string $table, int $versionUid): ?VersionState
    {
        $version = $this->versioningFields($table, $versionUid);
        if (!$this->isVersionOfExistingRecord($table, $version)) {
            return null;
        }
        $fields = $this->comparableFieldsFactory->forTable($table);
        $versionValues = $this->recordValues->of($table, $versionUid, $fields);
        $liveValues = $this->recordValues->of($table, (int)$version['t3ver_oid'], $fields);
        $changed = $this->knownChanges($table, $versionUid, $fields, $versionValues, $liveValues);
        return $this->detectAndSave($table, $versionUid, $versionValues, $liveValues, $changed, $fields);
    }

    /**
     * Recomputes the versions of existing records in all workspace-aware
     * tables, optionally limited to one workspace.
     *
     * @return list<VersionState>
     */
    public function recomputeAll(?int $workspaceId = null): array
    {
        $states = [];
        foreach ($this->tcaSchemaFactory->all() as $schema) {
            if (!$schema->isWorkspaceAware()) {
                continue;
            }
            $table = $schema->getName();
            $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
            $queryBuilder->getRestrictions()->removeAll();
            $queryBuilder
                ->select('uid')
                ->from($table)
                ->where($queryBuilder->expr()->gt('t3ver_oid', 0));
            if ($workspaceId === null) {
                $queryBuilder->andWhere($queryBuilder->expr()->gt('t3ver_wsid', 0));
            } else {
                $queryBuilder->andWhere($queryBuilder->expr()->eq('t3ver_wsid', $queryBuilder->createNamedParameter($workspaceId, Connection::PARAM_INT)));
            }
            foreach ($queryBuilder->executeQuery()->fetchFirstColumn() as $versionUid) {
                $state = $this->recompute($table, (int)$versionUid);
                if ($state !== null) {
                    $states[] = $state;
                }
            }
        }
        return $states;
    }

    public function recomputeVersionsOf(string $table, int $liveUid): void
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $versionUids = $queryBuilder
            ->select('uid')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('t3ver_oid', $queryBuilder->createNamedParameter($liveUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->gt('t3ver_wsid', 0)
            )
            ->executeQuery()
            ->fetchFirstColumn();
        foreach ($versionUids as $versionUid) {
            $this->recompute($table, (int)$versionUid);
        }
    }

    /**
     * The recorded changes of the version; for a version without state they
     * are taken from its history. A version with only its creation in the
     * history, such as an inline child core versions with its parent, has no
     * changes. Without complete history, or with relation fields that history
     * cannot attribute, the changes are unknown.
     *
     * @param array<string, string|null> $versionValues
     * @param array<string, string|null> $liveValues
     * @return array<string, string|null>|null
     */
    private function knownChanges(string $table, int $versionUid, ComparableFields $fields, array $versionValues, array $liveValues): ?array
    {
        $state = $this->versionStateRepository->find($table, $versionUid);
        if ($state !== null) {
            return $state->changed;
        }
        $originals = $this->versionHistory->originals($table, $versionUid);
        if ($originals === null) {
            return null;
        }
        $changed = [];
        foreach ($fields->names() as $field) {
            if ($fields->isRelation($field)) {
                if ($versionValues[$field] !== $liveValues[$field]) {
                    return null;
                }
            } elseif (array_key_exists($field, $originals)) {
                $changed[$field] = $originals[$field];
            }
        }
        return $changed;
    }

    /**
     * @param array<string, string|null> $versionValues
     * @param array<string, string|null> $liveValues
     * @param array<string, string|null>|null $changed
     */
    private function detectAndSave(string $table, int $versionUid, array $versionValues, array $liveValues, ?array $changed, ComparableFields $fields): VersionState
    {
        $now = (int)$this->context->getPropertyFromAspect('date', 'timestamp');
        $state = $this->conflictDetector->detect($versionValues, $liveValues, $changed, $fields, $now);
        $this->versionStateRepository->save($table, $versionUid, $state);
        return $state;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function versioningFields(string $table, int $uid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->select('t3ver_oid', 't3ver_wsid', 't3ver_state')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? null : $row;
    }

    /**
     * @param array<string, mixed>|null $row
     */
    private function isVersionOfExistingRecord(string $table, ?array $row): bool
    {
        return $row !== null
            && (int)$row['t3ver_oid'] > 0
            && (int)$row['t3ver_wsid'] > 0
            && in_array(CoreVersionState::tryFrom((int)$row['t3ver_state']), self::VERSION_STATES, true)
            && $this->versioningFields($table, (int)$row['t3ver_oid']) !== null;
    }
}
