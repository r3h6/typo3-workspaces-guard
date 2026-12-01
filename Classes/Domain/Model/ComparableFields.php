<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * The fields of a table whose values are compared between a workspace
 * version and its live record. Relation fields (inline, file, MM) cannot be
 * carried from live into a version and are compared by the records they
 * relate to.
 */
final readonly class ComparableFields
{
    /**
     * @param list<string> $names
     * @param list<string> $relations subset of $names
     */
    public function __construct(
        private array $names,
        private array $relations = [],
    ) {}

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return $this->names;
    }

    public function isRelation(string $field): bool
    {
        return in_array($field, $this->relations, true);
    }
}
