<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Service;

use R3H6\WorkspacesGuard\Domain\Model\ComparableFields;
use R3H6\WorkspacesGuard\Domain\Model\VersionState;

/**
 * Computes the conflict state of a workspace version from its values, the
 * values of the current live record and the fields the workspace changed.
 */
final readonly class ConflictDetector
{
    /**
     * @param array<string, string|null> $version comparable values of the version
     * @param array<string, string|null> $live comparable values of the live record
     * @param array<string, string|null>|null $changed field => original value; null if unknown
     */
    public function detect(array $version, array $live, ?array $changed, ComparableFields $fields, int $now): VersionState
    {
        if ($changed === null) {
            return $this->detectWithUnknownChanges($version, $live, $fields, $now);
        }

        $stillChanged = [];
        $conflicts = [];
        foreach ($fields->names() as $field) {
            if (array_key_exists($field, $changed)) {
                $original = $changed[$field];
                if ($version[$field] === $original) {
                    continue;
                }
                $stillChanged[$field] = $original;
                if ($live[$field] !== $original && $live[$field] !== $version[$field]) {
                    $conflicts[] = $field;
                }
            } elseif ($fields->isRelation($field) && $live[$field] !== $version[$field]) {
                $conflicts[] = $field;
            }
        }
        return new VersionState($stillChanged, $conflicts, false, $now);
    }

    /**
     * Without known changes, a version that equals live has no changes, and
     * any difference makes the version unverifiable.
     *
     * @param array<string, string|null> $version
     * @param array<string, string|null> $live
     */
    private function detectWithUnknownChanges(array $version, array $live, ComparableFields $fields, int $now): VersionState
    {
        foreach ($fields->names() as $field) {
            if ($version[$field] !== $live[$field]) {
                return new VersionState(null, [], true, $now);
            }
        }
        return new VersionState([], [], false, $now);
    }
}
