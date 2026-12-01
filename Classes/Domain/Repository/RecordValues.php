<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Repository;

use R3H6\WorkspacesGuard\Domain\Model\ComparableFields;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Reads the comparable values of a live record or a workspace version as
 * database string representation. Relation fields hold relation counts in
 * the row, so they are resolved to the list of related live uids instead.
 */
final readonly class RecordValues
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private TcaSchemaFactory $tcaSchemaFactory,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function of(string $table, int $uid, ComparableFields $fields): array
    {
        $row = $this->row($table, $uid);
        $values = [];
        foreach ($fields->names() as $field) {
            $values[$field] = $fields->isRelation($field)
                ? $this->relatedLiveUids($table, $field, $row)
                : ($row[$field] === null ? null : (string)$row[$field]);
        }
        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $table, int $uid): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder
            ->select('*')
            ->from($table)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchAssociative();
        if ($row === false) {
            throw new \RuntimeException(sprintf('Record %s:%d not found', $table, $uid), 1764500001);
        }
        return $row;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function relatedLiveUids(string $table, string $field, array $row): string
    {
        $config = $this->tcaSchemaFactory->get($table)->getField($field)->getConfiguration();
        $workspaceId = (int)$row['t3ver_wsid'];
        $relations = GeneralUtility::makeInstance(RelationHandler::class);
        $relations->setWorkspaceId($workspaceId);
        $relations->setUseLiveReferenceIds(true);
        $relations->setUseLiveParentIds(true);
        $relations->start(
            (string)$row[$field],
            $config['foreign_table'] ?? $config['allowed'] ?? '',
            $config['MM'] ?? '',
            (int)$row['uid'],
            $table,
            $config
        );
        $relations->processDeletePlaceholder();
        return implode(',', $relations->getValueArray(count($relations->tableArray) > 1));
    }
}
