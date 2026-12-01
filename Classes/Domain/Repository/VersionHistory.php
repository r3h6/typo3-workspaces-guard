<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Repository;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\History\RecordHistoryStore;

/**
 * Reads what a workspace version changed from its own record history.
 */
final readonly class VersionHistory
{
    public function __construct(private ConnectionPool $connectionPool) {}

    /**
     * The value each field held before its first change in the version, as
     * database string representation. Null if the history no longer reaches
     * back to the creation of the version: garbage collection removes the
     * oldest rows first, so changes may be missing once the insert row is
     * gone.
     *
     * @return array<string, string|null>|null
     */
    public function originals(string $table, int $versionUid): ?array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_history');
        $rows = $queryBuilder
            ->select('actiontype', 'history_data')
            ->from('sys_history')
            ->where(
                $queryBuilder->expr()->eq('tablename', $queryBuilder->createNamedParameter($table)),
                $queryBuilder->expr()->eq('recuid', $queryBuilder->createNamedParameter($versionUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->in('actiontype', $queryBuilder->createNamedParameter([RecordHistoryStore::ACTION_ADD, RecordHistoryStore::ACTION_MODIFY], Connection::PARAM_INT_ARRAY))
            )
            ->orderBy('tstamp')
            ->addOrderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
        if (!in_array(RecordHistoryStore::ACTION_ADD, array_map(intval(...), array_column($rows, 'actiontype')), true)) {
            return null;
        }

        $originals = [];
        foreach ($rows as $row) {
            if ((int)$row['actiontype'] !== RecordHistoryStore::ACTION_MODIFY) {
                continue;
            }
            $oldRecord = json_decode($row['history_data'], true, 512, JSON_THROW_ON_ERROR)['oldRecord'] ?? [];
            foreach ($oldRecord as $field => $value) {
                if (!array_key_exists($field, $originals)) {
                    $originals[$field] = $value === null ? null : (string)$value;
                }
            }
        }
        return $originals;
    }
}
