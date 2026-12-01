<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\BlockedPublication;
use R3H6\WorkspacesGuard\Domain\Model\Publication;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use R3H6\WorkspacesGuard\Domain\Repository\RecordValues;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Checks a version right before it is published, from the current records.
 */
final readonly class PublishGuard
{
    public function __construct(
        private VersionStateService $versionStateService,
        private ComparableFieldsFactory $comparableFieldsFactory,
        private RecordValues $recordValues,
        private ConnectionPool $connectionPool,
        private PublishDependencies $publishDependencies,
    ) {}

    /**
     * Checks every publication from the current records. Blocked ones, and
     * the records published together with them, are returned; all others
     * take the live values of the fields the workspace did not change.
     *
     * @param list<Publication> $publications
     * @return list<BlockedPublication>
     */
    public function guard(array $publications): array
    {
        $states = [];
        $published = [];
        $blocked = [];
        $byKey = [];
        foreach ($publications as $publication) {
            $key = $publication->key();
            $byKey[$key] = $publication;
            $published[$publication->table][] = $publication->liveUid;
            $states[$key] = $this->versionStateService->recompute($publication->table, $publication->versionUid);
            if ($states[$key]?->isBlocked()) {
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
            } elseif ($states[$key] !== null) {
                $this->keepLiveValues($publication->table, $publication->liveUid, $publication->versionUid, $states[$key]);
            }
        }
        return $blockedPublications;
    }

    /**
     * Gives every non-relation field the workspace did not change the current
     * live value. The raw update keeps the stage, history and timestamp of
     * the version.
     */
    private function keepLiveValues(string $table, int $liveUid, int $versionUid, VersionState $state): void
    {
        if ($state->isBlocked()) {
            throw new \LogicException(sprintf('Version %s:%d is blocked', $table, $versionUid), 1764500002);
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
        if ($liveValuesToKeep !== []) {
            $this->connectionPool->getConnectionForTable($table)->update($table, $liveValuesToKeep, ['uid' => $versionUid]);
        }
    }
}
