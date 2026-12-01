<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\TableColumnType;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;

/**
 * Groups the records of a publish that ext:workspaces publishes together:
 * inline and file parents with their children.
 */
final readonly class PublishDependencies
{
    public function __construct(
        private TcaSchemaFactory $tcaSchemaFactory,
        private ConnectionPool $connectionPool,
    ) {}

    /**
     * The blocked records together with every record of the publish that
     * shares an inline or file parent-child group with one of them, each
     * mapped to the blocked record of its group.
     *
     * @param array<string, list<int>> $published table => live uids of the publish
     * @param array<string, list<int>> $blocked table => live uids
     * @return array<string, string> "table:uid" => "table:uid" of the blocking record
     */
    public function blockedWithCause(array $published, array $blocked): array
    {
        $groupOf = [];
        foreach ($published as $table => $uids) {
            foreach ($uids as $uid) {
                $groupOf[$table . ':' . $uid] = $table . ':' . $uid;
            }
        }
        foreach ($this->parentChildPairs($published) as [$parent, $child]) {
            $this->join($groupOf, $parent, $child);
        }

        $causeOfGroup = [];
        foreach ($blocked as $table => $uids) {
            foreach ($uids as $uid) {
                $causeOfGroup[$this->root($groupOf, $table . ':' . $uid)] ??= $table . ':' . $uid;
            }
        }
        $result = [];
        foreach ($blocked as $table => $uids) {
            foreach ($uids as $uid) {
                $result[$table . ':' . $uid] = $table . ':' . $uid;
            }
        }
        foreach (array_keys($groupOf) as $record) {
            $cause = $causeOfGroup[$this->root($groupOf, $record)] ?? null;
            if ($cause !== null) {
                $result[$record] ??= $cause;
            }
        }
        return $result;
    }

    /**
     * @param array<string, list<int>> $published
     * @return list<array{0: string, 1: string}>
     */
    private function parentChildPairs(array $published): array
    {
        $pairs = [];
        foreach (array_keys($published) as $parentTable) {
            if (!$this->tcaSchemaFactory->has($parentTable)) {
                continue;
            }
            foreach ($this->tcaSchemaFactory->get($parentTable)->getFields() as $field) {
                $config = $field->getConfiguration();
                $childTable = $config['foreign_table'] ?? '';
                if (!$field->isType(TableColumnType::INLINE, TableColumnType::FILE) || !isset($config['foreign_field']) || !isset($published[$childTable])) {
                    continue;
                }
                foreach ($this->childRows($childTable, $published[$childTable], $config) as $child) {
                    $parentUid = (int)$child[$config['foreign_field']];
                    $pointsToParentTable = !isset($config['foreign_table_field']) || $child[$config['foreign_table_field']] === $parentTable;
                    if ($pointsToParentTable && in_array($parentUid, $published[$parentTable], true)) {
                        $pairs[] = [$parentTable . ':' . $parentUid, $childTable . ':' . $child['uid']];
                    }
                }
            }
        }
        return $pairs;
    }

    /**
     * @param list<int> $uids
     * @param array<string, mixed> $config
     * @return list<array<string, mixed>>
     */
    private function childRows(string $childTable, array $uids, array $config): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($childTable);
        $queryBuilder->getRestrictions()->removeAll();
        return $queryBuilder
            ->select('*')
            ->from($childTable)
            ->where($queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)))
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * @param array<string, string> $groupOf
     */
    private function join(array &$groupOf, string $a, string $b): void
    {
        $groupOf[$this->root($groupOf, $a)] = $this->root($groupOf, $b);
    }

    /**
     * @param array<string, string> $groupOf
     */
    private function root(array $groupOf, string $record): string
    {
        while ($groupOf[$record] !== $record) {
            $record = $groupOf[$record];
        }
        return $record;
    }
}
