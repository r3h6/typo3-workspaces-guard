<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * What the guard did to a publish beyond keeping live values: the
 * publications it removed and those it let publish over conflicts.
 */
final readonly class PublishReport
{
    /**
     * @param list<BlockedPublication> $blocked
     * @param list<OverriddenPublication> $overridden
     */
    public function __construct(
        public array $blocked,
        public array $overridden,
    ) {}
}
