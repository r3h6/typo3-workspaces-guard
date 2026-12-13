<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * A publication with conflicts or unknown changes that its workspace allows
 * to publish over live.
 */
final readonly class OverriddenPublication
{
    public function __construct(
        public Publication $publication,
        public VersionState $state,
    ) {}
}
