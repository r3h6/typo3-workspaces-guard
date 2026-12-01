<?php

declare(strict_types=1);

namespace R3H6\WorkspacesGuard\Domain\Model;

/**
 * One record of a publish: the live record and the version replacing it.
 */
final readonly class Publication
{
    public function __construct(
        public string $table,
        public int $liveUid,
        public int $versionUid,
    ) {}

    public function key(): string
    {
        return $this->table . ':' . $this->liveUid;
    }
}
