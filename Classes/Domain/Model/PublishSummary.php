<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * The publish outcomes since the last summary, grouped for display: records
 * not published, published over conflicts and published with unknown
 * changes, in this order. Each group lists a limited number of records and
 * counts the others.
 */
final readonly class PublishSummary
{
    public const NOT_PUBLISHED = 'notPublished';
    public const PUBLISHED_OVER_CONFLICTS = 'publishedOverConflicts';
    public const PUBLISHED_WITH_UNKNOWN_CHANGES = 'publishedWithUnknownChanges';
    private const LISTED_PER_GROUP = 10;

    /**
     * @var array<self::NOT_PUBLISHED|self::PUBLISHED_*, non-empty-list<PublishOutcome>>
     */
    public array $groups;

    /**
     * @param list<PublishOutcome> $outcomes
     */
    public function __construct(array $outcomes)
    {
        $groups = [self::NOT_PUBLISHED => [], self::PUBLISHED_OVER_CONFLICTS => [], self::PUBLISHED_WITH_UNKNOWN_CHANGES => []];
        foreach ($outcomes as $outcome) {
            $groups[self::groupOf($outcome)][] = $outcome;
        }
        $this->groups = array_filter($groups);
    }

    public function isEmpty(): bool
    {
        return $this->groups === [];
    }

    public function hasNotPublished(): bool
    {
        return isset($this->groups[self::NOT_PUBLISHED]);
    }

    /**
     * @param self::NOT_PUBLISHED|self::PUBLISHED_* $group
     * @return list<PublishOutcome>
     */
    public function listed(string $group): array
    {
        return array_slice($this->groups[$group] ?? [], 0, self::LISTED_PER_GROUP);
    }

    /**
     * @param self::NOT_PUBLISHED|self::PUBLISHED_* $group
     */
    public function unlisted(string $group): int
    {
        return max(0, count($this->groups[$group] ?? []) - self::LISTED_PER_GROUP);
    }

    /**
     * @param self::NOT_PUBLISHED|self::PUBLISHED_* $group
     * @return list<string>
     */
    public function workspaces(string $group): array
    {
        return array_values(array_unique(array_map(static fn(PublishOutcome $outcome): string => $outcome->workspace, $this->groups[$group] ?? [])));
    }

    /**
     * @return self::NOT_PUBLISHED|self::PUBLISHED_*
     */
    private static function groupOf(PublishOutcome $outcome): string
    {
        return match (true) {
            $outcome->kind === PublishOutcome::BLOCKED => self::NOT_PUBLISHED,
            $outcome->unverifiable => self::PUBLISHED_WITH_UNKNOWN_CHANGES,
            default => self::PUBLISHED_OVER_CONFLICTS,
        };
    }
}
