<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * A publication the guard removed from a publish: blocked by its own state
 * (conflicts or unverifiable), or by a blocked record of its group.
 */
final readonly class BlockedPublication
{
    public function __construct(
        public Publication $publication,
        public ?VersionState $state,
        public ?Publication $blockedBy,
    ) {}
}
