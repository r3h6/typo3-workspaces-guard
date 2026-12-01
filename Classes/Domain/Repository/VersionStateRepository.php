<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Repository;

use R3H6\WorkspacesGuard\Domain\Model\VersionState;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * Reads and writes the conflict state column of a record with raw queries,
 * so neither history nor tstamp nor the workspace stage change.
 */
final readonly class VersionStateRepository
{
    public const COLUMN = 'tx_workspacesguard_state';

    public function __construct(private ConnectionPool $connectionPool) {}

    public function find(string $table, int $uid): ?VersionState
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $json = $queryBuilder
            ->select(self::COLUMN)
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
        return is_string($json) ? VersionState::fromArray(json_decode($json, true, 512, JSON_THROW_ON_ERROR)) : null;
    }

    public function save(string $table, int $uid, ?VersionState $state): void
    {
        $this->connectionPool->getConnectionForTable($table)
            ->update($table, [self::COLUMN => $state?->toArray()], ['uid' => $uid]);
    }
}
