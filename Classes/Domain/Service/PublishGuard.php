<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\BlockedPublication;
use R3H6\WorkspacesGuard\Domain\Model\OverriddenPublication;
use R3H6\WorkspacesGuard\Domain\Model\Publication;
use R3H6\WorkspacesGuard\Domain\Model\PublishReport;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\RecordValues;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Checks a version right before it is published, from the current records.
 */
final readonly class PublishGuard
{
    public const ALLOW_CONFLICTS = 'tx_workspacesguard_allow_conflicts';

    public function __construct(
        private VersionStateService $versionStateService,
        private ComparableFieldsFactory $comparableFieldsFactory,
        private RecordValues $recordValues,
        private ConnectionPool $connectionPool,
        private PublishDependencies $publishDependencies,
    ) {}

    /**
     * Checks every publication from the current records. Blocked ones, and
     * the records published together with them, are reported as blocked;
     * those of a workspace that allows publishing over conflicts as
     * overridden. All others, and overridden ones in conflict, take the live
     * values of the fields the workspace did not change.
     *
     * @param list<Publication> $publications
     */
    public function guard(array $publications): PublishReport
    {
        $states = [];
        $published = [];
        $blocked = [];
        $overridden = [];
        $byKey = [];
        $allowsConflicts = [];
        foreach ($publications as $publication) {
            $key = $publication->key();
            $byKey[$key] = $publication;
            $published[$publication->table][] = $publication->liveUid;
            $version = $this->versioningFields($publication);
            // Core refuses to publish a version over another live record.
            $states[$key] = (int)$version['t3ver_oid'] === $publication->liveUid
                ? $this->versionStateService->recompute($publication->table, $publication->versionUid)
                : null;
            if (!$states[$key]?->isBlocked()) {
                continue;
            }
            $workspace = (int)$version['t3ver_wsid'];
            $allowsConflicts[$workspace] ??= $this->allowsConflicts($workspace);
            if ($allowsConflicts[$workspace]) {
                $overridden[] = new OverriddenPublication($publication, $states[$key]);
            } else {
                $blocked[$publication->table][] = $publication->liveUid;
            }
        }
        $causes = $blocked === [] ? [] : $this->publishDependencies->blockedWithCause($published, $blocked);

        $blockedPublications = [];
        foreach ($publications as $publication) {
            $key = $publication->key();
            $cause = $causes[$key] ?? null;
            if ($cause === $key) {
                $blockedPublications[] = new BlockedPublication($publication, $states[$key], null);
            } elseif ($cause !== null) {
                $blockedPublications[] = new BlockedPublication($publication, null, $byKey[$cause]);
            } elseif ($states[$key] !== null && !$states[$key]->unverifiable) {
                $this->keepLiveValues($publication->table, $publication->liveUid, $publication->versionUid, $states[$key]);
            }
        }
        return new PublishReport($blockedPublications, $overridden);
    }

    /**
     * @return array{t3ver_oid: int|string, t3ver_wsid: int|string}
     */
    private function versioningFields(Publication $publication): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($publication->table);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder->select('t3ver_oid', 't3ver_wsid')
            ->from($publication->table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($publication->versionUid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        return $row === false ? ['t3ver_oid' => 0, 't3ver_wsid' => 0] : $row;
    }

    private function allowsConflicts(int $workspace): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_workspace');
        $queryBuilder->getRestrictions()->removeAll();
        return (bool)$queryBuilder->select(self::ALLOW_CONFLICTS)
            ->from('sys_workspace')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($workspace, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
    }

    /**
     * Gives every non-relation field the workspace did not change the current
     * live value. The raw update keeps the stage, history and timestamp of
     * the version.
     */
    private function keepLiveValues(string $table, int $liveUid, int $versionUid, VersionState $state): void
    {
        if ($state->changed === null) {
            throw new \LogicException(sprintf('Changes of version %s:%d are unknown', $table, $versionUid), 1764500002);
        }
        $fields = $this->comparableFieldsFactory->forTable($table);
        $liveValues = $this->recordValues->of($table, $liveUid, $fields);
        $versionValues = $this->recordValues->of($table, $versionUid, $fields);
        $liveValuesToKeep = [];
        foreach ($fields->names() as $field) {
            if (!$fields->isRelation($field) && !array_key_exists($field, $state->changed) && $liveValues[$field] !== $versionValues[$field]) {
                $liveValuesToKeep[$field] = $liveValues[$field];
            }
        }
        if ($liveValuesToKeep === []) {
            return;
        }
        // The values are database strings already: Connection::update() would
        // convert them again, and encode the value of a JSON column twice.
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->update($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($versionUid, Connection::PARAM_INT)));
        foreach ($liveValuesToKeep as $field => $value) {
            $queryBuilder->set($field, $value);
        }
        $queryBuilder->executeStatement();
    }
}
