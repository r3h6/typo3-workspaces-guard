<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * A workspace version that cannot be published until it is resolved.
 */
final readonly class ConflictingVersion
{
    public function __construct(
        public string $table,
        public int $liveUid,
        public int $versionUid,
        public int $workspaceId,
        public int $pageId,
        public VersionState $state,
    ) {}
}
